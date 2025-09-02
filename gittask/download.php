<?php
require(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/filelib.php');

global $DB;

$cmid = required_param('id', PARAM_INT);
$sid  = required_param('sid', PARAM_INT);
require_sesskey();

$cm      = get_coursemodule_from_id('gittask', $cmid, 0, false, MUST_EXIST);
$course  = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, false, $cm);
require_capability('mod/gittask:grade', $context);

// Close the session early to avoid blocking other requests while streaming.
\core\session\manager::write_close();

$sub = $DB->get_record('gittask_solution', ['id' => $sid], '*', MUST_EXIST);
if ((int)$sub->gittaskid !== (int)$cm->instance) {
    throw new moodle_exception('invalidrecord', 'error');
}

$repo = trim($sub->repository ?? '');
if ($repo === '') {
    throw new moodle_exception('cannotdownloadrepo', 'mod_gittask');
}

$appId      = (int)get_config('mod_gittask', 'githubapp_id');
$appSlug    = trim((string)get_config('mod_gittask', 'githubapp_slug'));
$privatePEM = (string)get_config('mod_gittask', 'githubapp_privatekey');
if (!$appId || !$appSlug || !$privatePEM) {
    throw new moodle_exception('githubapp_not_configured', 'mod_gittask');
}

function githubapp_make_jwt(int $appid, string $pem): string {
    $pem = str_replace(["\r\n", "\r"], "\n", trim($pem));
    if (strpos($pem, 'BEGIN ') === false) {
        $body = preg_replace('/\s+/', '', $pem);
        $pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PRIVATE KEY-----\n";
    }
    $priv = openssl_pkey_get_private($pem);
    if (!$priv) {
        throw new moodle_exception('invalidpem', 'mod_gittask');
    }
    $header  = ['alg' => 'RS256', 'typ' => 'JWT'];
    $iat = time() - 60; $exp = $iat + 9 * 60;
    $payload = ['iat' => $iat, 'exp' => $exp, 'iss' => $appid];
    $b64 = fn($d) => rtrim(strtr(base64_encode(json_encode($d, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
    $signing = $b64($header) . '.' . $b64($payload);
    if (!openssl_sign($signing, $signature, $priv, OPENSSL_ALGO_SHA256)) {
        throw new moodle_exception('jwtsignfail', 'mod_gittask');
    }
    return $signing . '.' . rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
}

function githubapp_get_install_token(int $appid, string $pem, int $installationId): string {
    $jwt = githubapp_make_jwt($appid, $pem);
    $curl = new curl();
    $options = [
        'CURLOPT_HTTPHEADER' => [
            'Authorization: Bearer ' . $jwt,
            'Accept: application/vnd.github+json',
            'User-Agent: Moodle-gittask'
        ],
        'CURLOPT_POSTFIELDS' => json_encode(new stdClass())
    ];
    $resp = $curl->post("https://api.github.com/app/installations/{$installationId}/access_tokens", [], $options);
    $data = json_decode($resp, true);
    if (!is_array($data) || empty($data['token'])) {
        throw new moodle_exception('cannotcreatetoken', 'mod_gittask');
    }
    return $data['token'];
}

$bearer = '';
if (!empty($sub->installation_id)) {
    $bearer = githubapp_get_install_token($appId, $privatePEM, (int)$sub->installation_id);
} else if (!empty($sub->accesstoken)) {
    $bearer = $sub->accesstoken;
} else {
    throw new moodle_exception('cannotdownloadrepo', 'mod_gittask');
}

if (!preg_match('~github.com/([^/]+)/([^/]+)~', $repo, $m)) {
    throw new moodle_exception('cannotdownloadrepo', 'mod_gittask');
}
$owner = $m[1];
$reponame = preg_replace('/\.git$/', '', $m[2]);

$zipurl = "https://api.github.com/repos/{$owner}/{$reponame}/zipball";
$curl = new curl();
$options = [
    'CURLOPT_HTTPHEADER' => [
        'Authorization: Bearer ' . $bearer,
        'Accept: application/vnd.github+json',
        'User-Agent: Moodle-gittask'
    ],
    'CURLOPT_FOLLOWLOCATION' => true,
];

$tempdir = make_temp_directory('gittask');
$tempfile = tempnam($tempdir, 'repo');

// Download the archive directly to disk to avoid storing it in memory.
$result = $curl->download($zipurl, $tempfile, $options);
if ($result !== true) {
    throw new moodle_exception('cannotdownloadrepo', 'mod_gittask');
}
$info = $curl->get_info();
if (!is_array($info) || (int)($info['http_code'] ?? 0) !== 200) {
    @unlink($tempfile);
    throw new moodle_exception('cannotdownloadrepo', 'mod_gittask');
}

// Stream the downloaded file to the browser and clean up.
$filename = $owner . '-' . $reponame . '.zip';
send_temp_file($tempfile, $filename);
