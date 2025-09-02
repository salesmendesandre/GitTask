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

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Git Task';
$string['modulename'] = 'Git Task';
$string['modulenameplural'] = 'Git Tasks';
$string['nogittaskinstances'] = 'No Git Task instances found';

$string['gittaskname'] = 'Activity name';
$string['gittaskname_help'] = 'The name of this Git Task activity shown to students in the course.';
$string['gittasksettings'] = 'Git Task settings';
$string['gittaskfieldset'] = 'Git Task';

$string['gittask:addinstance'] = 'Add a new Git Task activity';
$string['gittask:view'] = 'View Git Task';
$string['gittask:submit'] = 'Submit to Git Task';
$string['gittask:grade'] = 'Grade Git Task submissions';
$string['gittask:viewgrades'] = 'View grades in Git Task';

$string['settings_githubapp_title'] = 'GitHub App';
$string['settings_githubapp_desc'] = 'Configure the GitHub App (App ID, slug and private key) to let students install the app on a single repository with read-only permissions.';
$string['githubapp_id'] = 'App ID';
$string['githubapp_id_desc'] = 'Numeric App ID from your GitHub App settings.';
$string['githubapp_slug'] = 'App slug';
$string['githubapp_slug_desc'] = 'The URL slug of your GitHub App (e.g. git-task).';
$string['githubapp_privatekey'] = 'Private key (PEM)';
$string['githubapp_privatekey_desc'] = 'Paste the PEM private key generated in your GitHub App. Keep it secret.';
$string['githubapp_not_configured'] = 'GitHub App is not configured (App ID/slug/private key missing).';
$string['invalidpem'] = 'Invalid private key.';
$string['jwtsignfail'] = 'Could not sign JWT.';
$string['cannotcreatetoken'] = 'Could not create installation token.';
$string['githubapp_state_mismatch'] = 'GitHub App state mismatch. Please try again.';

$string['submitrepo'] = 'Submit repository';
$string['connectgithub'] = 'Connect with GitHub';
$string['selectrepository'] = 'Select a repository';
$string['send'] = 'Send';
$string['submitrepo_help'] = 'Connect with GitHub to authorise a repository and complete your submission.';
$string['repository'] = 'Repository';
$string['submitted'] = 'Submitted on';
$string['managesubmissions'] = 'Manage submissions';
$string['managesubmissions_desc'] = 'View and manage student submissions.';
$string['nosubmissions'] = 'No submissions yet.';
$string['student'] = 'Student';
$string['status'] = 'Status';
$string['submittedon'] = 'Submitted on';
$string['lastmodified'] = 'Last modified';
$string['actions'] = 'Actions';
$string['final'] = 'Final';
$string['draft'] = 'Draft';
$string['confirmdeletesubmission'] = 'Are you sure you want to delete the submission of {$a}? This action cannot be undone.';
$string['submissiondeleted'] = 'The submission has been deleted.';
$string['submitalreadyfinal'] = 'Your submission has already been sent.';
$string['downloadzip'] = 'Download ZIP';
$string['cannotdownloadrepo'] = 'Could not download repository.';
$string['eventcoursemoduleviewed'] = 'Git Task viewed';
