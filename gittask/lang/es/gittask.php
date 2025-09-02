<?php
// Este archivo forma parte de Moodle - https://moodle.org/
//
// Moodle es software libre: puedes redistribuirlo y/o modificarlo
// bajo los términos de la Licencia Pública General de GNU publicada por
// la Free Software Foundation, ya sea la versión 3 de la licencia o
// (a tu elección) cualquier versión posterior.
//
// Moodle se distribuye con la esperanza de que sea útil,
// pero SIN NINGUNA GARANTÍA; ni siquiera la garantía implícita de
// COMERCIABILIDAD o IDONEIDAD PARA UN PROPÓSITO PARTICULAR. Véase la
// Licencia Pública General de GNU para más detalles.
//
// Deberías haber recibido una copia de la Licencia Pública General de GNU
// junto con Moodle.  En caso contrario, consulta <https://www.gnu.org/licenses/>.

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Git Task';
$string['modulename'] = 'Git Task';
$string['modulenameplural'] = 'Actividades Git Task';
$string['nogittaskinstances'] = 'No se encontraron actividades Git Task.';

$string['gittaskname'] = 'Nombre de la actividad';
$string['gittaskname_help'] = 'Nombre de la actividad Git Task mostrado a los estudiantes en el curso.';
$string['gittasksettings'] = 'Configuración de Git Task';
$string['gittaskfieldset'] = 'Git Task';

$string['gittask:addinstance'] = 'Añadir una nueva actividad Git Task';
$string['gittask:view'] = 'Ver Git Task';
$string['gittask:submit'] = 'Enviar a Git Task';
$string['gittask:grade'] = 'Calificar entregas de Git Task';
$string['gittask:viewgrades'] = 'Ver calificaciones en Git Task';

$string['settings_githubapp_title'] = 'Aplicación de GitHub';
$string['settings_githubapp_desc'] = 'Configura la aplicación de GitHub (App ID, slug y clave privada) para que los estudiantes la instalen en un único repositorio con permisos de solo lectura.';
$string['githubapp_id'] = 'ID de la aplicación';
$string['githubapp_id_desc'] = 'ID numérico de tu aplicación de GitHub.';
$string['githubapp_slug'] = 'Slug de la aplicación';
$string['githubapp_slug_desc'] = 'Slug de la URL de tu aplicación de GitHub (p. ej. git-task).';
$string['githubapp_privatekey'] = 'Clave privada (PEM)';
$string['githubapp_privatekey_desc'] = 'Pega la clave privada PEM generada en tu aplicación de GitHub. Manténla en secreto.';
$string['githubapp_not_configured'] = 'La aplicación de GitHub no está configurada (falta App ID/slug/clave privada).';
$string['invalidpem'] = 'Clave privada inválida.';
$string['jwtsignfail'] = 'No se pudo firmar el JWT.';
$string['cannotcreatetoken'] = 'No se pudo crear el token de instalación.';
$string['githubapp_state_mismatch'] = 'Desajuste de estado de la aplicación de GitHub. Inténtalo de nuevo.';

$string['submitrepo'] = 'Entregar repositorio';
$string['connectgithub'] = 'Conectar con GitHub';
$string['selectrepository'] = 'Selecciona un repositorio';
$string['send'] = 'Enviar';
$string['submitrepo_help'] = 'Conecta con GitHub para autorizar un repositorio y completar tu entrega.';
$string['repository'] = 'Repositorio';
$string['submitted'] = 'Enviado el';
$string['managesubmissions'] = 'Gestionar entregas';
$string['managesubmissions_desc'] = 'Ver y administrar las entregas de los estudiantes.';
$string['nosubmissions'] = 'No hay entregas aún.';
$string['student'] = 'Alumno';
$string['status'] = 'Estado';
$string['submittedon'] = 'Enviado el';
$string['lastmodified'] = 'Última modificación';
$string['actions'] = 'Acciones';
$string['final'] = 'Final';
$string['draft'] = 'Borrador';
$string['confirmdeletesubmission'] = '¿Seguro que quieres borrar la entrega de {$a}? Esta acción no se puede deshacer.';
$string['submissiondeleted'] = 'La entrega ha sido borrada.';
$string['submitalreadyfinal'] = 'Tu entrega ya ha sido enviada.';
$string['downloadzip'] = 'Descargar ZIP';
$string['cannotdownloadrepo'] = 'No se pudo descargar el repositorio.';
$string['eventcoursemoduleviewed'] = 'Git Task vista';
