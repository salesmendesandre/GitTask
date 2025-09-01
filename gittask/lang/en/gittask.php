<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Plugin strings are defined here.
 *
 * @package     mod_gittask
 * @category    string
 * @copyright   2025 André Filipe Sales Mendes <salesmendesandre@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Git Task';
$string['modulename'] = 'Git Task ';
$string['modulenameplural'] = 'Git Task';
$string['gittaskname'] = 'Name of Git Task activity';

$string['gittask:addinstance'] = 'Add a new Git Task activity';
$string['gittask:view'] = 'View Git Task';
$string['gittaskname'] = 'Activity name';
$string['gittaskname_help'] = 'The name of this Git Task activity shown to students in the course.';
$string['gittask:addinstance'] = 'Add a new Git Task activity';
$string['gittask:view'] = 'View Git Task';
$string['gittask:submit'] = 'Submit/update personal data for Git Task';
$string['gittask:grade'] = 'Grade Git Task submissions';
$string['gittask:viewgrades'] = 'View grades in Git Task';

$string['settings_oauth_title'] = 'GitHub OAuth';
$string['settings_oauth_desc'] = 'Configure the OAuth 2 issuer to be used by the Gittask activity to let students authorise GitHub and select a repository.';
$string['githubissuerid'] = 'OAuth 2 issuer';
$string['githubissuerid_desc'] = 'Select the OAuth 2 issuer (Site administration → Server → OAuth 2 services) that points to GitHub.';
$string['githubscopes'] = 'Login scopes';
$string['githubscopes_desc'] = 'Space-separated list of OAuth scopes requested on login. Example: <code>repo read:user</code>.';
$string['githuboffline'] = 'Request offline access';
$string['githuboffline_desc'] = 'If enabled, the module will request offline access (refresh tokens) when supported.';

$string['submitrepo'] = 'Submit repository';
$string['connectgithub'] = 'Connect with GitHub';
$string['selectrepository'] = 'Select a repository';
$string['currentrepository'] = 'Current repository';
$string['save'] = 'Save';
$string['reposaved'] = 'Repository saved.';
$string['githubnotconfigured'] = 'GitHub OAuth2 is not configured.';
$string['github_connect_help'] = 'To submit, first connect your GitHub account and authorise access so we can list your repositories.';
$string['github_connected_as'] = 'GitHub access granted.';

$string['settings_oauth_title'] = 'GitHub OAuth';
$string['settings_oauth_desc_custom'] = 'Custom OAuth flow handled by the plugin (no Moodle core OAuth).';
$string['githubclientid'] = 'GitHub Client ID';
$string['githubclientid_desc'] = 'Client ID of your GitHub OAuth App.';
$string['githubclientsecret'] = 'GitHub Client Secret';
$string['githubclientsecret_desc'] = 'Client Secret of your GitHub OAuth App.';
$string['githubscopes'] = 'Scopes';
$string['githubscopes_desc'] = 'Space-separated OAuth scopes, e.g. "repo read:user".';
$string['connectgithub'] = 'Connect with GitHub';
$string['submitrepo'] = 'Submit repository';
$string['selectrepository'] = 'Select a repository';
$string['currentrepository'] = 'Current repository';
$string['github_connect_help'] = 'To submit, first connect your GitHub account and authorise access so we can list your repositories.';
$string['reposaved'] = 'Repository saved.';
$string['oauth_state_mismatch'] = 'OAuth state mismatch. Please try again.';
$string['github_not_configured'] = 'GitHub Client ID/Secret not configured.';
$string['save'] = 'Save';
$string['github_connected_as'] = 'GitHub access granted.';

$string['settings_githubapp_title'] = 'GitHub App';
$string['settings_githubapp_desc'] = 'Configure the GitHub App (App ID, slug and private key) to let students install the app on a single repository with read-only permissions.';
$string['githubapp_id'] = 'App ID';
$string['githubapp_id_desc'] = 'Numeric App ID from your GitHub App settings.';
$string['githubapp_slug'] = 'App slug';
$string['githubapp_slug_desc'] = 'The URL slug of your GitHub App (e.g. git-task).';
$string['githubapp_privatekey'] = 'Private key (PEM)';
$string['githubapp_privatekey_desc'] = 'Paste the PEM private key generated in your GitHub App. Keep it secret.';
$string['installapp'] = 'Install the GitHub App';
$string['submitrepo'] = 'Submit repository';
$string['selectrepository'] = 'Select a repository';
$string['currentrepository'] = 'Current repository';
$string['save'] = 'Save';
$string['reposaved'] = 'Repository saved.';
$string['githubapp_not_configured'] = 'GitHub App is not configured (App ID/slug/private key missing).';
$string['githubapp_state_mismatch'] = 'GitHub App state mismatch. Please try again.';

$string['finalize'] = 'Mark as final';
$string['finalize_help'] = 'If checked, this submission will be locked as final. After the deadline, you will no longer be able to edit it.';
$string['submitfinal'] = 'Enviar';

$string['submitfinal'] = 'Enviar (final)';
$string['savechanges'] = 'Guardar';

$string['submitrepo'] = 'Entregar';
$string['repository'] = 'Repositorio';
$string['submitted']  = 'Enviado el';
$string['managesubmissions'] = 'Gestionar entregas';
$string['nosubmissions'] = 'No hay entregas aún.';
$string['student'] = 'Alumno';
$string['repository'] = 'Repositorio';
$string['status'] = 'Estado';
$string['submittedon'] = 'Enviado el';
$string['lastmodified'] = 'Última modificación';
$string['actions'] = 'Acciones';
$string['final'] = 'Final';
$string['draft'] = 'Borrador';
$string['confirmdeletesubmission'] = '¿Seguro que quieres borrar la entrega de {$a}? Esta acción no se puede deshacer.';
$string['submissiondeleted'] = 'La entrega ha sido borrada.';
$string['managesubmissions'] = 'Gestionar entregas';

$string['managesubmissions'] = 'Gestionar entregas';
$string['managesubmissions_desc'] = 'Ver y administrar las entregas de los estudiantes.';
$string['submitrepo'] = 'Entregar';
$string['submitrepo_help'] = 'Conecta con GitHub para autorizar un repositorio y completar tu entrega.';
$string['connectgithub'] = 'Conectar con GitHub';
$string['repository'] = 'Repositorio';
$string['submitted'] = 'Enviado el';
$string['submitalreadyfinal'] = 'Tu entrega ya ha sido enviada.';
