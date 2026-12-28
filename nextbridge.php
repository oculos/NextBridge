<?php

/**
 * NextBridge - Nextcloud integration for Roundcube.
 *
 * Bridges Roundcube with Nextcloud for file operations, calendar, and more.
 * When embedded in Nextcloud, functionality is provided by the parent
 * Nextcloud window via postMessage API.
 *
 * @author Laurent Dinclaux <laurent@gecka.nc>
 * @copyright 2026 Gecka
 * @license AGPL-3.0-or-later
 */

require_once __DIR__ . '/lib/nextbridge_engine.php';
require_once __DIR__ . '/lib/nextbridge_itip.php';

/**
 * NextBridge RoundCube plugin main class.
 *
 * Provides Nextcloud integration for file attachments,
 * cloud storage, and calendar operations.
 */
class nextbridge extends rcube_plugin
{
    /**
     * Task filter - all tasks excluding login and logout.
     *
     * @var string
     */
    public $task = '?(?!login|logout).*';

    /**
     * RoundCube instance.
     *
     * @var rcube
     */
    public $rc;

    /**
     * Default file extensions for "Open in Nextcloud" (option nextbridge_open_types).
     *
     * @var string[]
     */
    public const OPEN_TYPES = [
        'doc', 'docx', 'docm', 'dot', 'dotx', 'odt', 'ott', 'rtf',
        'xls', 'xlsx', 'xlsm', 'xlt', 'xltx', 'ods', 'ots', 'csv',
        'ppt', 'pptx', 'pptm', 'pot', 'potx', 'odp', 'otp',
        'vsdx',
    ];

    /**
     * NextBridge engine instance.
     *
     * @var nextbridge_engine
     */
    private $engine;

    /**
     * Initialize the plugin.
     *
     * @return void
     */
    public function init(): void
    {
        $this->rc = rcube::get_instance();
        $this->load_config();
        $this->add_hook('startup', [$this, 'startup']);
        $this->register_action('plugin.nextbridge-itip-reply', [$this, 'itipReply']);
        $this->register_action('plugin.nextbridge-itip-mark', [$this, 'itipMark']);
        $this->add_hook('message_load', [$this, 'messageLoad']);
        $this->add_hook('preferences_list', [$this, 'preferencesList']);
        $this->add_hook('preferences_save', [$this, 'preferencesSave']);
    }

    /**
     * Preferences hook: the "Open in Nextcloud" options, in Displaying Messages.
     *
     * @param array $args Hook arguments.
     *
     * @return array The hook arguments.
     */
    public function preferencesList(array $args): array
    {
        if ($args['section'] !== 'mailview') {
            return $args;
        }

        $this->add_texts('localization/');
        $config = $this->rc->config;
        $dontOverride = (array) $config->get('dont_override', []);
        $options = [];

        if (!in_array('nextbridge_open_folder', $dontOverride, true)) {
            $id = 'rcmfd_nextbridge_open_folder';
            $input = new html_inputfield(['name' => '_nextbridge_open_folder', 'id' => $id, 'size' => 40]);
            $options['nextbridge_open_folder'] = [
                'title'   => html::label($id, rcube::Q($this->gettext('openfolder'))),
                'content' => $input->show(self::openFolder($config->get('nextbridge_open_folder', 'Mail attachments'))),
            ];
        }

        if (!in_array('nextbridge_open_on_click', $dontOverride, true)) {
            $id = 'rcmfd_nextbridge_open_on_click';
            $checkbox = new html_checkbox(['name' => '_nextbridge_open_on_click', 'id' => $id, 'value' => 1]);
            $options['nextbridge_open_on_click'] = [
                'title'   => html::label($id, rcube::Q($this->gettext('openonclick'))),
                'content' => $checkbox->show($config->get('nextbridge_open_on_click') ? 1 : 0),
            ];
        }

        if ($options) {
            $args['blocks']['nextbridge'] = [
                'name'    => rcube::Q($this->gettext('opensettings')),
                'options' => $options,
            ];
        }

        return $args;
    }

    /**
     * Preferences hook: save the "Open in Nextcloud" options.
     *
     * @param array $args Hook arguments.
     *
     * @return array The hook arguments.
     */
    public function preferencesSave(array $args): array
    {
        if ($args['section'] !== 'mailview') {
            return $args;
        }

        $dontOverride = (array) $this->rc->config->get('dont_override', []);

        if (!in_array('nextbridge_open_folder', $dontOverride, true)) {
            $args['prefs']['nextbridge_open_folder'] = self::openFolder(
                rcube_utils::get_input_string('_nextbridge_open_folder', rcube_utils::INPUT_POST)
            );
        }

        if (!in_array('nextbridge_open_on_click', $dontOverride, true)) {
            $args['prefs']['nextbridge_open_on_click'] = !empty($_POST['_nextbridge_open_on_click']);
        }

        return $args;
    }

    /**
     * Clean up the folder for attachments opened in Nextcloud: a relative path, without
     * empty, "." or ".." parts.
     *
     * @param mixed $folder The folder as configured or entered.
     *
     * @return string The folder, e.g. "Mail attachments" or "Documents/Mail"; '' is the top folder.
     */
    public static function openFolder($folder): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', (string) $folder)) as $part) {
            $part = trim(preg_replace('/[\x00-\x1f\x7f]/', '', $part));
            if ($part !== '' && $part !== '.' && $part !== '..') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /**
     * Message load hook: tell the invitation banner what was already done with the message
     * (the answer sent and whether it went into the calendar, kept as IMAP keywords).
     *
     * @param array $args Hook arguments.
     *
     * @return array The hook arguments.
     */
    public function messageLoad(array $args): array
    {
        $action = $this->rc->action;
        if ($this->rc->task !== 'mail' || ($action !== 'show' && $action !== 'preview')) {
            return $args;
        }

        $message = $args['object'] ?? null;
        $flags = $message && !empty($message->headers->flags) ? (array) $message->headers->flags : [];
        $status = null;
        foreach (nextbridge_engine::ITIP_STATUS_FLAGS as $value => $flag) {
            if (!empty($flags[ltrim($flag, '$')])) {
                $status = $value;
            }
        }

        $this->rc->output->set_env('nextbridge_itip_state', [
            'status'   => $status,
            'calendar' => !empty($flags[ltrim(nextbridge_engine::ITIP_CALENDAR_FLAG, '$')]),
        ]);

        return $args;
    }

    /**
     * Action handler: remember on the message what was done with it. Expects _uid and _mbox
     * by POST, and optionally _status (accepted, tentative or declined) when the answer was
     * sent by Nextcloud, and _calendar=0 when the event did not go into the calendar.
     *
     * @return void
     */
    public function itipMark(): void
    {
        if (!$this->engine) {
            $this->engine = new nextbridge_engine($this);
        }

        $this->engine->markItip(
            (string) rcube_utils::get_input_string('_uid', rcube_utils::INPUT_POST),
            (string) rcube_utils::get_input_string('_mbox', rcube_utils::INPUT_POST, true),
            strtoupper((string) rcube_utils::get_input_string('_status', rcube_utils::INPUT_POST)) ?: null,
            rcube_utils::get_input_string('_calendar', rcube_utils::INPUT_POST) !== '0'
        );

        $this->rc->output->send();
    }

    /**
     * Action handler: answer a calendar invitation (accept, tentative, decline).
     *
     * Sends a METHOD:REPLY to the organizer through Roundcube's own SMTP. Expects
     * _uid, _mbox and _part (the invitation's MIME part) and _status (accepted,
     * tentative or declined) by POST, and _calendar=1 when the event was put into the
     * calendar. On success the answer is remembered on the message (IMAP keywords).
     *
     * @return void
     */
    public function itipReply(): void
    {
        $this->add_texts('localization/');

        if (!$this->engine) {
            $this->engine = new nextbridge_engine($this);
        }

        $status = strtoupper((string) rcube_utils::get_input_string('_status', rcube_utils::INPUT_POST));
        $error = $this->engine->sendItipReply(
            (string) rcube_utils::get_input_string('_uid', rcube_utils::INPUT_POST),
            (string) rcube_utils::get_input_string('_mbox', rcube_utils::INPUT_POST, true),
            (string) rcube_utils::get_input_string('_part', rcube_utils::INPUT_POST),
            $status,
            mb_substr((string) rcube_utils::get_input_string('_note', rcube_utils::INPUT_POST), 0, 2000)
        );

        if ($error !== null) {
            $this->rc->output->show_message('nextbridge.' . $error, 'error');
        } else {
            $this->engine->markItip(
                (string) rcube_utils::get_input_string('_uid', rcube_utils::INPUT_POST),
                (string) rcube_utils::get_input_string('_mbox', rcube_utils::INPUT_POST, true),
                $status,
                !empty(rcube_utils::get_input_string('_calendar', rcube_utils::INPUT_POST))
            );
            $this->rc->output->command('plugin.nextbridge_itip_replied', ['status' => strtolower($status)]);
        }

        $this->rc->output->send();
    }

    /**
     * Startup hook handler, initializes NextBridge UI.
     *
     * @param array $args Hook arguments.
     *
     * @return array The hook arguments.
     */
    public function startup(array $args): array
    {
        if ($this->rc->output->type != 'html') {
            return $args;
        }

        if (!$this->engine) {
            $this->engine = new nextbridge_engine($this);
        }

        $this->engine->ui($this);

        return $args;
    }
}
