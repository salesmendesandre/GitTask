<?php
namespace mod_gittask\event;

defined('MOODLE_INTERNAL') || die();

/**
 * Event fired when a gittask module is viewed.
 */
class course_module_viewed extends \core\event\course_module_viewed {

    protected function init(): void {
        $this->data['objecttable'] = 'gittask'; // <-- nombre lógico de tu tabla principal
        parent::init();
    }

    public static function get_name() {
        return get_string('eventcoursemoduleviewed', 'mod_gittask');
    }

    public function get_description() {
        return "The user with id '{$this->userid}' viewed the gittask activity with id '{$this->objectid}'.";
    }

    public function get_url() {
        return new \moodle_url('/mod/gittask/view.php', ['id' => $this->contextinstanceid]);
    }
}
