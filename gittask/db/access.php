<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify it under the terms of the GNU GPL v3.
// See the GNU General Public License for more details.

defined('MOODLE_INTERNAL') || die();

$capabilities = [

    // Ver la actividad.
    'mod/gittask:view' => [
        'captype'      => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'guest'           => CAP_ALLOW,
            'student'         => CAP_ALLOW,
            'teacher'         => CAP_ALLOW,
            'editingteacher'  => CAP_ALLOW,
            'manager'         => CAP_ALLOW,
        ],
    ],

    // Añadir nuevas instancias al curso (requerida por el selector de actividades).
    'mod/gittask:addinstance' => [
        'captype'      => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes'   => [
            'editingteacher'  => CAP_ALLOW,
            'manager'         => CAP_ALLOW,
        ],
        'clonepermissionsfrom' => 'moodle/course:manageactivities',
    ],

    // Enviar/actualizar datos propios (p.ej., token y entrega).
    'mod/gittask:submit' => [
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'student'         => CAP_ALLOW,
            'teacher'         => CAP_ALLOW,
            'editingteacher'  => CAP_ALLOW,
            'manager'         => CAP_ALLOW,
        ],
    ],

    // Calificar entregas (si tu módulo usa calificación).
    'mod/gittask:grade' => [
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'teacher'         => CAP_ALLOW,
            'editingteacher'  => CAP_ALLOW,
            'manager'         => CAP_ALLOW,
        ],
        'clonepermissionsfrom' => 'moodle/grade:manage',
    ],

    // Ver el libro de calificaciones dentro del módulo.
    'mod/gittask:viewgrades' => [
        'captype'      => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'teacher'         => CAP_ALLOW,
            'editingteacher'  => CAP_ALLOW,
            'manager'         => CAP_ALLOW,
        ],
        'clonepermissionsfrom' => 'moodle/grade:viewall',
    ],
];
