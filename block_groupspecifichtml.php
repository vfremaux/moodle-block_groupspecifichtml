<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

/**
 * Main class of the block_groupspecifichtml plugin.
 *
 * @package   block_groupspecifichtml
 * @author    Valery Fremaux (valery.fremaux@gmail.com)
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL
 * @copyright 2012 Valery Fremaux (valery.fremaux@gmail.com)
 */

/**
 * Block groupspecifichtml class.
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 */
class block_groupspecifichtml extends block_base {
    /**
     * Standard initialization.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_groupspecifichtml');
    }

    /**
     * Where the block can be added.
     * @return array
     */
    public function applicable_formats() {
        return ['all' => false, 'course' => true, 'admin' => false, 'my' => false];
    }

    /**
     * Instance specialization.
     */
    public function specialization() {
        $defaulttitle = format_string(get_string('newhtmlblock', 'block_groupspecifichtml'));
        $this->title = isset($this->config->title) ? format_string($this->config->title) : $defaulttitle;
    }

    /**
     * Tells if several instances are allowed on a page.
     * @return bool
     */
    public function instance_allow_multiple() {
        return true;
    }

    /**
     * Block content.
     * @return mixed
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    public function get_content() {
        global $COURSE, $CFG, $USER;

        if ($this->content !== null) {
            return $this->content;
        }

        $filteropt = new StdClass();
        $filteropt->overflowdiv = true;
        if ($this->content_is_trusted()) {
            // Fancy html allowed only on course, category and system blocks.
            $filteropt->noclean = true;
        }

        $this->content = new StdClass();

        $this->content->text = '';

        $usegroupmenu = true;
        if (has_capability('moodle/site:accessallgroups', context_course::instance($COURSE->id))) {
            $usegroupmenu = true;
        } else {
            $usergroupings = groups_get_user_groups($COURSE->id, $USER->id);
            if (count($usergroupings) == 1) {
                $usergroups = array_pop($usergroupings);
                if (count($usergroups) == 1) {
                    $usegroupmenu = false;
                    $uniquegroup = array_pop($usergroups);
                }
            }
        }

        $coursegroups = groups_get_all_groups($COURSE->id);
        if (($coursegroups) && $usegroupmenu) {
            $this->content->text .= groups_print_course_menu($COURSE, $CFG->wwwroot.'/course/view.php?id='.$COURSE->id, true);
        }

        $gid = 0 + groups_get_course_group($COURSE, $USER->id);
        if (@$uniquegroup && !$gid) {
            $gid = $uniquegroup;
        }

        $textkeys = ['text_all'];
        if (!empty($coursegroups)) {
            $textkeys[] = 'text_'.$gid;
        }

        foreach ($textkeys as $tk) {
            if (isset($this->config->$tk)) {
                $format = FORMAT_HTML;
                // Check to see if the format has been properly set on the config.
                $formatkey = str_replace('text_', 'format_', $tk);
                if (isset($this->config->$formatkey)) {
                    $format = $this->config->$formatkey;
                }
                // Rewrite url. The common content and the specific ones have distinct file areas.
                [$filearea, $itemid] = $this->get_file_location($tk);
                $this->config->$tk = file_rewrite_pluginfile_urls(
                    $this->config->$tk,
                    'pluginfile.php',
                    $this->context->id,
                    'block_groupspecifichtml',
                    $filearea,
                    $itemid
                );
                /*
                 * Default to FORMAT_HTML which is what will have been used before the
                 * editor was properly implemented for the block.
                 */
                $this->content->text .= format_text($this->config->$tk, $format, $filteropt);
            } else {
                $this->content->text .= '';
            }
        }

        $this->content->footer = '';

        unset($filteropt); // Memory footprint.

        if (empty($this->content->text)) {
            $this->content->text = '&nbsp;';
        }

        return $this->content;
    }

    /**
     * Get where the files of a content are stored.
     *
     * @param string $textkey the configuration key of the content, "text_all" or "text_<id>".
     * @return array the file area, and the item id or null for the common content.
     */
    protected function get_file_location($textkey) {
        if ($textkey == 'text_all') {
            return ['content', null];
        }
        return ['specific', (int)str_replace('text_', '', $textkey)];
    }

    /**
     * Serialize and store config data
     */
    public function instance_config_save($data, $nolongerused = false) {
        global $COURSE;

        $config = clone($data);
        // Move embedded files into a proper filearea and adjust HTML links to match.
        $config->text_all = file_save_draft_area_files(
            $data->text_all['itemid'],
            $this->context->id,
            'block_groupspecifichtml',
            'content',
            0,
            ['subdirs' => true],
            $data->text_all['text']
        );
        $config->format_all = $data->text_all['format'];

        $config->text_0 = file_save_draft_area_files(
            $data->text_0['itemid'],
            $this->context->id,
            'block_groupspecifichtml',
            'specific',
            0,
            ['subdirs' => true],
            $data->text_0['text']
        );
        $config->format_0 = $data->text_0['format'];

        $groups = groups_get_all_groups($COURSE->id);
        if (!empty($groups)) {
            foreach ($groups as $g) {
                $textkey = 'text_'.$g->id;
                $formatkey = 'format_'.$g->id;
                $config->{$textkey} = file_save_draft_area_files(
                    $data->{$textkey}['itemid'],
                    $this->context->id,
                    'block_groupspecifichtml',
                    'specific',
                    $g->id,
                    ['subdirs' => true],
                    $data->{$textkey}['text']
                );
                $config->{$formatkey} = $data->{$textkey}['format'];
            }
        }

        parent::instance_config_save($config, $nolongerused);
    }

    /**
     * Instance delete.
     * @return bool
     */
    public function instance_delete() {

        $fs = get_file_storage();
        $fs->delete_area_files($this->context->id, 'block_groupspecifichtml');
        return true;
    }

    /**
     * Content is trusted.
     * @return bool
     */
    public function content_is_trusted() {
        global $SCRIPT;

        if (!$context = context::instance_by_id($this->instance->parentcontextid)) {
            return false;
        }

        // Find out if this block is on the profile page.
        if ($context->contextlevel == CONTEXT_USER) {
            if ($SCRIPT === '/my/index.php') {
                // This is exception - page is completely private, nobody else may see content there that is why we allow JS here.
                return true;
            } else {
                // No JS on public personal pages, it would be a big security issue.
                return false;
            }
        }

        return true;
    }

    /**
     * The block should only be dockable when the title of the block is not empty
     * and when parent allows docking.
     *
     * @return bool
     */
    public function instance_can_be_docked() {
        return (!empty($this->config->title) && parent::instance_can_be_docked());
    }

    /*
     * Hide the title bar when none set..
     */
    /**
     * Hide header.
     * @return mixed
     */
    public function hide_header() {
        return empty($this->config->title);
    }
}
