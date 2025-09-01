<?php
require('../../config.php');
require_once($CFG->libdir.'/formslib.php');
require_once($CFG->libdir.'/filelib.php');

global $USER, $SESSION, $DB;

/**
 * submit.php (versión auto-redirect)
 * - Si NO hay instalación/token => redirige directamente a GitHub App (sin mostrar botón).
 * - Tras volver de GitHub con installation_id => guarda token SOLO en sesión y vuelve aquí.
 * - Lista repos autorizados y permite seleccionar uno y Enviar (siempre definitivo).
 * - Al enviar => guarda en BD y redirige a view.php.
 */

// ------------------ 0) OBTENER CMID (id) ------------------
$cmid = optional_param('id', 0, PARAM_INT);

// Intenta recuperarlo del state si viene en la vuelta
$rawstate = optional_param('state', '', PARAM_RAW_TRIMMED);
if (!$cmid && $rawstate) {
    $tmp = strtr($rawstate, '-_', '+/');
    $tmp .= str_repeat('=', (4 - strlen($tmp) % 4) % 4);
    $decoded = json_decode(base64_decode($tmp), true);
    if (is_array($decoded) && !empty($decoded['cmid'])) {
        $cmid = (int)$decoded['cmid'];
    }
}
// Último recurso: sesión
if (!$cmid && !empty($SESSION->gittask_submit_cmid)) {
    $cmid = (int)$SESSION->gittask_submit_cmid;
}
if (!$cmid) {
    throw new moodle_exception('missingparam', 'error', '', 'id');
}

// Opcional: reset del estado temporal forzado desde view.php
if (optional_param('reset', 0, PARAM_BOOL)) {
    unset($SESSION->gittask_install, $SESSION->gittask_oauth_state, $SESSION->gittask_submit_cmid);
    redirect(new moodle_url('/mod/gittask/submit.php', ['id' => $cmid]));
    exit;
}

// ------------------ 1) CONTEXTO / ACCESO ------------------
$cm      = get_coursemodule_from_id('gittask', $cmid, 0, false, MUST_EXIST);
$course  = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, false, $cm);
require_capability('mod/gittask:submit', $context);

// Página
$PAGE->set_url('/mod/gittask/submit.php', ['id' => $cmid]);
$PAGE->set_context($context);
$PAGE->set_title(get_string('submitrepo', 'mod_gittask'));
$PAGE->set_heading(format_string($course->fullname));
$submiturl = new moodle_url('/mod/gittask/submit.php', ['id' => $cmid]);
$viewurl   = new moodle_url('/mod/gittask/view.php',   ['id' => $cmid]);

// Config GitHub App
$appId      = (int)get_config('mod_gittask', 'githubapp_id');
$appSlug    = trim((string)get_config('mod_gittask', 'githubapp_slug'));
$privatePEM = (string)get_config('mod_gittask', 'githubapp_privatekey');
if (!$appId || !$appSlug || !$privatePEM) {
    throw new moodle_exception('githubapp_not_configured', 'mod_gittask');
}

// ------------------ 2) HELPERS GITHUB APP ------------------
function githubapp_make_jwt(int $appid, string $pem): string {
    $pem = str_replace(["\r\n", "\r"], "\n", trim($pem));
    if (strpos($pem, 'BEGIN ') === false) {
        $body = preg_replace('/\s+/', '', $pem);
        $pem = "-----BEGIN PRIVATE KEY-----\n".chunk_split($body, 64, "\n")."-----END PRIVATE KEY-----\n";
    }
    $priv = openssl_pkey_get_private($pem);
    if (!$priv) {
        throw new moodle_exception('invalidpem', 'mod_gittask');
    }
    $header  = ['alg' => 'RS256', 'typ' => 'JWT'];
    $iat = time() - 60; $exp = $iat + 9*60;
    $payload = ['iat'=>$iat,'exp'=>$exp,'iss'=>$appid];
    $b64 = fn($d)=>rtrim(strtr(base64_encode(json_encode($d, JSON_UNESCAPED_SLASHES)), '+/','-_'),'=');
    $signing = $b64($header).'.'.$b64($payload);
    if (!openssl_sign($signing, $signature, $priv, OPENSSL_ALGO_SHA256)) {
        throw new moodle_exception('jwtsignfail', 'mod_gittask');
    }
    return $signing.'.'.rtrim(strtr(base64_encode($signature), '+/','-_'),'=');
}
function githubapp_get_install_token(int $appid, string $pem, int $installationId): string {
    $jwt = githubapp_make_jwt($appid, $pem);
    $curl = new curl();
    $options = [
        'CURLOPT_HTTPHEADER' => [
            'Authorization: Bearer '.$jwt,
            'Accept: application/vnd.github+json',
            'User-Agent: Moodle-gittask'
        ],
        'CURLOPT_POSTFIELDS' => json_encode(new stdClass())
    ];
    $resp = $curl->post("https://api.github.com/app/installations/{$installationId}/access_tokens", [], $options);
    $data = json_decode($resp, true);
    if (empty($data['token'])) {
        throw new moodle_exception('cannotcreatetoken', 'mod_gittask');
    }
    return $data['token'];
}

// ------------------ 3) VUELTA DESDE GITHUB (installation_id) ------------------
$installationId = optional_param('installation_id', 0, PARAM_INT);

// Validación CSRF si venimos de vuelta (state firmado)
if ($installationId && $rawstate) {
    $tmp = strtr($rawstate, '-_', '+/');
    $tmp .= str_repeat('=', (4 - strlen($tmp) % 4) % 4);
    $decoded = json_decode(base64_decode($tmp), true);
    if (!is_array($decoded) || empty($decoded['csrf']) || empty($SESSION->gittask_oauth_state)
        || !hash_equals($SESSION->gittask_oauth_state, $decoded['csrf'])) {
        throw new moodle_exception('githubapp_state_mismatch', 'mod_gittask');
    }
}

if ($installationId) {
    // Obtener installation access token y almacenar SOLO en sesión (no BD)
    $token = githubapp_get_install_token($appId, $privatePEM, $installationId);

    $SESSION->gittask_submit_cmid = $cmid;
    $SESSION->gittask_install = [
        'cmid'            => $cmid,
        'installation_id' => $installationId,
        'token'           => $token,
        'time'            => time()
    ];

    // Ya podemos seleccionar repo → vuelve a submit.php
    redirect($submiturl);
    exit;
}

// ------------------ 4) CARGAR ENTREGA / ESTADO ------------------
$existing = $DB->get_record('gittask_solution', ['gittaskid'=>$cm->instance, 'userid'=>$USER->id]);

// ¿Entrega final ya registrada?
$isfinal       = $existing && ( !empty($existing->submitted) || !empty($existing->timesubmitted) );
$currentrepo   = $existing->repository      ?? null;

// Si ya enviada: mostrar resumen y salir.
if ($isfinal) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('submitrepo','mod_gittask'));
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->data[] = ['Alumno', fullname($USER)];
    $table->data[] = ['Estado', 'Enviado (final)'];
    $table->data[] = [
        'Repositorio',
        $currentrepo
            ? (preg_match('~^https?://~',$currentrepo)
                ? html_writer::link($currentrepo, s($currentrepo), ['target'=>'_blank','rel'=>'noopener'])
                : s($currentrepo))
            : '-'
    ];
    if (!empty($existing->timesubmitted)) {
        $table->data[] = ['Enviado el', userdate($existing->timesubmitted)];
    }
    echo html_writer::table($table);
    echo $OUTPUT->footer();
    exit;
}

// ------------------ 5) PREPARAR TOKEN/INSTALLATION (SESION o BD) ------------------
$bearer = '';
$instid = 0;

// Si ya hay registro con token/installation (caso raro de reintento antes de enviar)
if ($existing && !empty($existing->accesstoken) && !empty($existing->installation_id)) {
    $bearer = $existing->accesstoken;
    $instid = (int)$existing->installation_id;
}

// Si no, usar lo guardado temporalmente en sesión
if ((!$bearer || !$instid) && !empty($SESSION->gittask_install) && $SESSION->gittask_install['cmid'] == $cmid) {
    $bearer = $SESSION->gittask_install['token'] ?? '';
    $instid = (int)($SESSION->gittask_install['installation_id'] ?? 0);
}

// Si aún no hay instalación/token => REDIRECCIÓN DIRECTA a GitHub (sin botón)
if (!$bearer || !$instid) {
    $SESSION->gittask_submit_cmid = $cmid;
    $csrf = bin2hex(random_bytes(16));
    $SESSION->gittask_oauth_state = $csrf;
    $statepayload = ['csrf' => $csrf, 'cmid' => $cmid];
    $state = rtrim(strtr(base64_encode(json_encode($statepayload)), '+/', '-_'), '=');

    $installurl = new moodle_url("https://github.com/apps/{$appSlug}/installations/new", ['state' => $state]);
    // Redirige directamente, sin presentar botón
    redirect($installurl->out(false));
    exit;
}

// ------------------ 6) LISTAR REPOS AUTORIZADOS (con reintento si expira) ------------------
$curl = new curl();
$options = [
    'CURLOPT_HTTPHEADER' => [
        'Authorization: Bearer ' . $bearer,
        'Accept: application/vnd.github+json',
        'User-Agent: Moodle-gittask'
    ]
];
$repos = [];
$page = 1;
$retried = false;

do {
    $url = new moodle_url('https://api.github.com/installation/repositories', ['per_page'=>100, 'page'=>$page]);
    $resp = $curl->get($url->out(false), [], $options);
    $info = $curl->get_info();
    $http = (int)($info['http_code'] ?? 0);

    // Si token caducó (401), reintenta una vez generando un nuevo installation token
    if ($http === 401 && !$retried) {
        try {
            $newtoken = githubapp_get_install_token($appId, $privatePEM, $instid);
            if (!empty($SESSION->gittask_install) && $SESSION->gittask_install['cmid'] == $cmid) {
                $SESSION->gittask_install['token'] = $newtoken;
            }
            $bearer = $newtoken;
            $options['CURLOPT_HTTPHEADER'][0] = 'Authorization: Bearer ' . $bearer;
            $retried = true;
            continue; // reintenta esta página
        } catch (\moodle_exception $e) {
            // seguirá y mostrará sin repos
        }
    }

    $data = json_decode($resp, true);
    if (empty($data['repositories'])) break;
    $repos = array_merge($repos, $data['repositories']);
    $page++;
} while (count($data['repositories']) === 100);

$optionsrepos = [];
foreach ($repos as $r) {
    if (!empty($r['html_url']) && !empty($r['full_name'])) {
        $optionsrepos[$r['html_url']] = $r['full_name'] . (!empty($r['private']) ? ' (private)' : ' (public)');
    }
}

// Si por cualquier motivo no hay repos visibles, fuerza nueva instalación limpia
if (empty($optionsrepos)) {
    unset($SESSION->gittask_install, $SESSION->gittask_oauth_state, $SESSION->gittask_submit_cmid);
    $csrf = bin2hex(random_bytes(16));
    $SESSION->gittask_oauth_state = $csrf;
    $state = rtrim(strtr(base64_encode(json_encode(['csrf'=>$csrf,'cmid'=>$cmid])), '+/', '-_'), '=');
    $installurl = new moodle_url("https://github.com/apps/{$appSlug}/installations/new", ['state' => $state]);
    redirect($installurl->out(false));
    exit;
}

// ------------------ 7) FORMULARIO (envío SIEMPRE definitivo) ------------------
class mod_gittask_submit_form extends moodleform {
    public function definition() {
        $m = $this->_form;
        $opts = $this->_customdata['options'] ?? [];

        $m->addElement('select', 'repository', get_string('selectrepository', 'mod_gittask'), $opts);
        $m->addRule('repository', null, 'required', null, 'client');

        // En este flujo no hay borrador: siempre final.
        $m->addElement('hidden', 'finalize', '1');
        $m->setType('finalize', PARAM_BOOL);

        $m->addElement('hidden', 'id');
        $m->setType('id', PARAM_INT);

        $label = get_string_manager()->string_exists('send', 'mod_gittask')
            ? get_string('send', 'mod_gittask')
            : get_string('savechanges'); // fallback
        $this->add_action_buttons(true, $label);
    }
}
$mform = new mod_gittask_submit_form(null, ['options' => $optionsrepos]);
$mform->set_data(['id' => $cmid]);

if ($data = $mform->get_data()) {
    $now = time();

    // Usa installation/token desde sesión si no existen en BD aún
    $install_session = $SESSION->gittask_install ?? null;
    $installationIdToSave = $instid ?: (int)($install_session['installation_id'] ?? 0);
    $bearerToSave         = $bearer ?: (string)($install_session['token'] ?? '');

    $row = (object)[
        'gittaskid'       => $cm->instance,
        'userid'          => $USER->id,
        'installation_id' => $installationIdToSave,
        'repository'      => $data->repository,
        'accesstoken'     => $bearerToSave,
        'timemodified'    => $now,
        'submitted'       => 1,
        'timesubmitted'   => $now,
    ];

    if ($existing) {
        $row->id = $existing->id;
        $DB->update_record('gittask_solution', $row);
    } else {
        $row->timecreated = $now;
        $DB->insert_record('gittask_solution', $row);
    }

    // Limpia estado temporal
    unset($SESSION->gittask_install, $SESSION->gittask_oauth_state, $SESSION->gittask_submit_cmid);

    redirect($viewurl); // ← a la vista con resumen
    exit;
}

// ------------------ 8) RENDER ------------------
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('submitrepo','mod_gittask'));
$mform->display();
echo $OUTPUT->footer();
