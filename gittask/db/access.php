<?php
// This file is part of Moodle - http://moodle.org/.
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU GPL v3.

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

    // Añadir nuevas instancias al curso (selector de actividades).
    'mod/gittask:addinstance' => [
        'riskbitmask'   => RISK_XSS,
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_COURSE,
        'archetypes'    => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
        'clonepermissionsfrom' => 'moodle/course:manageactivities',
    ],

    // Enviar/actualizar la propia entrega (mejor solo estudiantes).
    'mod/gittask:submit' => [
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'student' => CAP_ALLOW,
            // Quita teacher/editingteacher si NO quieres que entreguen.
            // 'teacher'        => CAP_ALLOW,
            // 'editingteacher' => CAP_ALLOW,
            // 'manager'        => CAP_ALLOW,
        ],
    ],

    // Calificar entregas.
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

    // Ver calificaciones en el contexto del módulo.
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
