<?php
// This file is part of Moodle - https://moodle.org/ ...
require(__DIR__.'/../../config.php');
require_once(__DIR__.'/lib.php');

global $DB, $USER;

$id = optional_param('id', 0, PARAM_INT); // course module id
$g  = optional_param('g', 0, PARAM_INT);  // instance id

if ($id) {
    $cm = get_coursemodule_from_id('gittask', $id, 0, false, MUST_EXIST);
    $course  = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $gittask = $DB->get_record('gittask', ['id' => $cm->instance], '*', MUST_EXIST);
} else {
    $gittask = $DB->get_record('gittask', ['id' => $g], '*', MUST_EXIST);
    $course  = $DB->get_record('course', ['id' => $gittask->course], '*', MUST_EXIST);
    $cm      = get_coursemodule_from_instance('gittask', $gittask->id, $course->id, false, MUST_EXIST);
}

require_login($course, true, $cm);
$context = context_module::instance($cm->id);

// Evento de vista (si tienes la clase).
if (class_exists('\\mod_gittask\\event\\course_module_viewed')) {
    $event = \mod_gittask\event\course_module_viewed::create([
        'objectid' => $gittask->id,
        'context'  => $context,
    ]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('gittask', $gittask);
    $event->trigger();
}

$PAGE->set_url('/mod/gittask/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($gittask->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($gittask->name), 2);

// ===========================
// 1) BLOQUE: GESTIONAR ENTREGAS (PROFES)
// ===========================
if (has_capability('mod/gittask:grade', $context)) {
    echo html_writer::tag('h3',
        get_string_manager()->string_exists('managesubmissions', 'mod_gittask')
            ? get_string('managesubmissions', 'mod_gittask')
            : get_string('grades') // fallback
    );

    echo $OUTPUT->box_start('generalbox');

    $manageurl = new moodle_url('/mod/gittask/manage.php', ['id' => $cm->id]);
    echo html_writer::tag('p',
        get_string_manager()->string_exists('managesubmissions_desc', 'mod_gittask')
            ? get_string('managesubmissions_desc', 'mod_gittask')
            : get_string('viewallsubmissions') // fallback
    );
    // Botón gestionar
    echo $OUTPUT->single_button($manageurl,
        get_string_manager()->string_exists('managesubmissions', 'mod_gittask')
            ? get_string('managesubmissions', 'mod_gittask')
            : get_string('viewallsubmissions'),
        'get'
    );

    echo $OUTPUT->box_end();
    echo html_writer::empty_tag('hr');
}

// ===========================
// 2) BLOQUE: ENTREGA (ESTUDIANTE)
// ===========================
if (has_capability('mod/gittask:submit', $context)) {

    echo html_writer::tag('h3',
        get_string_manager()->string_exists('submission', 'assign')
            ? get_string('submission', 'assign') // título genérico “Entrega”
            : get_string('submit') // fallback
    );

    // Estado del usuario actual
    $existing = $DB->get_record('gittask_solution', [
        'gittaskid' => $cm->instance,
        'userid'    => $USER->id
    ]);

    $submitted     = $existing && ( !empty($existing->submitted) || !empty($existing->timesubmitted) );
    $repo          = $existing->repository     ?? null;
    $timesubmitted = $existing->timesubmitted  ?? 0;

    echo $OUTPUT->box_start('generalbox');

    if ($submitted) {
        // Resumen de la entrega final (sin CTA de envío).
        $table = new html_table();
        $table->attributes['class'] = 'generaltable';

        // Repositorio como enlace si es URL http/https
        $repolink = '-';
        if (!empty($repo)) {
            if (preg_match('~^https?://~i', $repo)) {
                $repolink = html_writer::link($repo, s($repo), ['target' => '_blank', 'rel' => 'noopener']);
            } else {
                $repolink = s($repo);
            }
        }

        $table->data[] = [get_string('user'), fullname($USER)];
        $table->data[] = [
            (get_string_manager()->string_exists('repository', 'mod_gittask')
                ? get_string('repository', 'mod_gittask')
                : 'Repository'),
            $repolink
        ];
        $table->data[] = [
            (get_string_manager()->string_exists('submitted', 'mod_gittask')
                ? get_string('submitted', 'mod_gittask')
                : get_string('submitted', 'assign')),
            $timesubmitted ? userdate($timesubmitted) : '-'
        ];

        echo html_writer::table($table);
        echo $OUTPUT->notification(
            (get_string_manager()->string_exists('submitalreadyfinal', 'mod_gittask')
                ? get_string('submitalreadyfinal', 'mod_gittask')
                : get_string('submissionstatus_submitted', 'assign')),
            'success'
        );

    } else {
        // CTA: Conectar con GitHub (inicia flujo en submit.php y resetea estado temporal)
        $submiturl = new moodle_url('/mod/gittask/submit.php', ['id' => $cm->id, 'reset' => 1]);

        // Texto/ayuda
        $intro = get_string_manager()->string_exists('submitrepo_help', 'mod_gittask')
            ? get_string('submitrepo_help', 'mod_gittask')
            : 'Conecta con GitHub para autorizar un repositorio e iniciar la entrega.';

        echo html_writer::tag('p', s($intro));

        // Botón “Conectar con GitHub”.
        $cta = get_string_manager()->string_exists('connectgithub', 'mod_gittask')
            ? get_string('connectgithub', 'mod_gittask')
            : 'Connect with GitHub';

        echo $OUTPUT->single_button($submiturl, $cta, 'get');
    }

    echo $OUTPUT->box_end();
}

echo $OUTPUT->footer();
