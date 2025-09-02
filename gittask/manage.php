<?php
// view for teachers: list and delete submissions
require(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/tablelib.php');

global $DB, $USER;

$cmid = required_param('id', PARAM_INT);

$cm      = get_coursemodule_from_id('gittask', $cmid, 0, false, MUST_EXIST);
$course  = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$context = context_module::instance($cm->id);
$gittask = $DB->get_record('gittask', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);

// Capacidad de profesor/gestión (puedes usar 'mod/gittask:grade' o crear 'mod/gittask:manage').
require_capability('mod/gittask:grade', $context);

$PAGE->set_url('/mod/gittask/manage.php', ['id' => $cmid]);
$PAGE->set_context($context);
$PAGE->set_title(get_string('managesubmissions', 'mod_gittask'));
$PAGE->set_heading(format_string($course->fullname));

// --- Acciones (borrar con confirmación) ---
$action = optional_param('action', '', PARAM_ALPHA);
$sid    = optional_param('sid', 0, PARAM_INT);

if ($action === 'delete' && $sid) {
    require_sesskey();

    // Confirm step?
    $confirm = optional_param('confirm', 0, PARAM_BOOL);
    $sub = $DB->get_record('gittask_solution', ['id' => $sid], '*', MUST_EXIST);

    // Seguridad: que pertenezca a esta actividad.
    if ((int)$sub->gittaskid !== (int)$cm->instance) {
        throw new moodle_exception('invalidrecord', 'error');
    }

    if ($confirm) {
        // Delete and redirect.
        $DB->delete_records('gittask_solution', ['id' => $sid]);
        redirect(
            new moodle_url('/mod/gittask/manage.php', ['id' => $cmid]),
            get_string('submissiondeleted', 'mod_gittask'),
            2
        );
    } else {
        // Show confirmation.
        echo $OUTPUT->header();
        echo $OUTPUT->heading(get_string('managesubmissions', 'mod_gittask'));
        $user = $DB->get_record('user', ['id' => $sub->userid], 'id,firstname,lastname,email', MUST_EXIST);
        $name = fullname($user);

        $yesurl = new moodle_url('/mod/gittask/manage.php', [
            'id'      => $cmid,
            'action'  => 'delete',
            'sid'     => $sid,
            'confirm' => 1,
            'sesskey' => sesskey(),
        ]);
        $nourl = new moodle_url('/mod/gittask/manage.php', ['id' => $cmid]);

        $msg = get_string('confirmdeletesubmission', 'mod_gittask', format_string($name));
        echo $OUTPUT->confirm($msg, $yesurl, $nourl);
        echo $OUTPUT->footer();
        exit;
    }
}

// --- Obtener entregas ---
$sql = "SELECT s.id, s.userid, s.repository, s.submitted, s.timesubmitted,
               s.timecreated, s.timemodified,
               u.firstname, u.lastname, u.email
          FROM {gittask_solution} s
          JOIN {user} u ON u.id = s.userid
         WHERE s.gittaskid = :gid
      ORDER BY COALESCE(s.timesubmitted, 0) DESC, s.timemodified DESC, s.timecreated DESC";
$params = ['gid' => $cm->instance];
$subs = $DB->get_records_sql($sql, $params);

// --- Render ---
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managesubmissions', 'mod_gittask'));

if (empty($subs)) {
    echo $OUTPUT->notification(get_string('nosubmissions', 'mod_gittask'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Tabla
$table = new html_table();
$table->attributes['class'] = 'generaltable';
$table->head = [
    get_string('student', 'mod_gittask'),
    get_string('repository', 'mod_gittask'),
    get_string('status', 'mod_gittask'),
    get_string('submittedon', 'mod_gittask'),
    get_string('lastmodified', 'mod_gittask'),
    get_string('actions', 'mod_gittask'),
];

foreach ($subs as $s) {
    $fullname = fullname((object)['firstname'=>$s->firstname, 'lastname'=>$s->lastname]);
    $repolabel = '-';
    if (!empty($s->repository)) {
        if (preg_match('~^https?://~i', $s->repository)) {
            $repolabel = html_writer::link($s->repository, s($s->repository), ['target'=>'_blank','rel'=>'noopener']);
        } else {
            $repolabel = s($s->repository);
        }
    }

    $status = !empty($s->submitted) || !empty($s->timesubmitted) ? get_string('final', 'mod_gittask') : get_string('draft', 'mod_gittask');
    $submittedon  = !empty($s->timesubmitted) ? userdate($s->timesubmitted) : '-';
    $lastmodified = !empty($s->timemodified)  ? userdate($s->timemodified) : '-';

    $downloadurl = new moodle_url('/mod/gittask/download.php', [
        'id' => $cmid,
        'sid' => $s->id,
        'sesskey' => sesskey(),
    ]);
    $downloadbtn = $OUTPUT->single_button($downloadurl, get_string('downloadzip', 'mod_gittask'), 'get');

    $deleteurl = new moodle_url('/mod/gittask/manage.php', [
        'id' => $cmid,
        'action' => 'delete',
        'sid' => $s->id,
        'sesskey' => sesskey(),
    ]);
    $deletebtn = $OUTPUT->single_button($deleteurl, get_string('delete'), 'get');

    $actions = html_writer::div($downloadbtn . $deletebtn);

    $row = new html_table_row([
        new html_table_cell($fullname),
        new html_table_cell($repolabel),
        new html_table_cell($status),
        new html_table_cell($submittedon),
        new html_table_cell($lastmodified),
        new html_table_cell($actions),
    ]);

    $table->data[] = $row;
}

echo html_writer::table($table);

// enlace volver a la actividad
$viewurl = new moodle_url('/mod/gittask/view.php', ['id' => $cmid]);
echo $OUTPUT->single_button($viewurl, get_string('back'), 'get');

echo $OUTPUT->footer();
