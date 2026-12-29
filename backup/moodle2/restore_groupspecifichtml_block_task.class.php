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
 * Restore groupspecifichtml block task of the block_groupspecifichtml plugin.
 *
 * @package     block_groupspecifichtml
 * @subpackage  backup-moodle2
 * @copyright 2003 onwards Eloy Lafuente (stronk7) {@link http://stronk7.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Specialised restore task for the groupspecifichtml block
 * (has own DB structures to backup)
 *
 * TODO: Finish phpdocs
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 */
class restore_groupspecifichtml_block_task extends restore_block_task {

    /**
     * Define my settings.
     */
    protected function define_my_settings() {
    }

    /**
     * Define my steps.
     */
    protected function define_my_steps() {
    }

    /**
     * Get fileareas.
     * @return array
     */
    public function get_fileareas() {
        return ['content', 'specific'];
    }

    /**
     * Get configdata encoded attributes.
     * @return array
     */
    public function get_configdata_encoded_attributes() {
        return []; // We need to encode some attrs in configdata.
    }

    /**
     * Define decode contents.
     * @return array
     */
    public static function define_decode_contents() {
        return [];
    }

    /**
     * Define decode rules.
     * @return array
     */
    public static function define_decode_rules() {
        return [];
    }

    /**
     * Return the new id of a mapping for the given itemname
     *
     * @param string $itemname the type of item
     * @param int $oldid the item ID from the backup
     * @param mixed $ifnotfound what to return if $oldid wasnt found. Defaults to false
     */
    public function get_mappingid($itemname, $oldid, $ifnotfound = false) {
        $mapping = $this->get_mapping($itemname, $oldid);
        return $mapping ? $mapping->newitemid : $ifnotfound;
    }

    /**
     * Return the complete mapping from the given itemname, itemid
     */
    public function get_mapping($itemname, $oldid) {
        return restore_dbops::get_backup_ids_record($this->plan->get_restoreid(), $itemname, $oldid);
    }

    /**
     * After restoring a full block data we reopen config data and remap the fields keys
     * that address dynamic mapping to groups.
     */
    public function after_restore() {
        global $DB;

        $blockid = $this->get_blockid();

        $configdata = $DB->get_field('block_instances', 'configdata', ['id' => $blockid]);
        if (empty($configdata)) {
            // Nothing to remap in an unconfigured block.
            return;
        }
        $data = unserialize_object(base64_decode($configdata));

        $newdata = new StdClass(); // We need make a new object to avoid group id collisions.

        $newids = [];
        $groupmap = [];
        foreach (get_object_vars($data) as $key => $info) {
            if (!preg_match('/^(text|format)_(\d+)$/', $key, $matches) || $matches[2] == 0) {
                // Common keys, including the content for ungrouped users (text_0). Do not change.
                $newdata->{$key} = $info;
                continue;
            }

            $newgid = $this->get_mappingid('group', $matches[2]);
            if (!$newgid) {
                // The group was not restored. Its content has no target any more.
                continue;
            }
            $groupmap[$matches[2]] = $newgid;
            $newkey = $matches[1].'_'.$newgid;
            $newdata->{$newkey} = $info;
            if ($matches[1] == 'text') {
                $newids[] = $newgid;
            }
        }

        $newdata->textids = implode(',', $newids);

        $configdata = base64_encode(serialize($newdata));
        $DB->set_field('block_instances', 'configdata', $configdata, ['id' => $blockid]);

        $this->remap_specific_files($groupmap);
    }

    /**
     * Files have been restored with the ids of the original groups. Bind them to the restored groups.
     *
     * @param array $groupmap the new group ids, keyed by original group id. Files of other groups are deleted.
     */
    protected function remap_specific_files(array $groupmap) {
        $fs = get_file_storage();
        $contextid = $this->get_contextid();
        $component = 'block_groupspecifichtml';

        // Use an intermediate area, as original and new ids may overlap.
        foreach ($fs->get_area_files($contextid, $component, 'specific', false, 'id', false) as $file) {
            $oldid = $file->get_itemid();
            if ($oldid == 0 || !empty($groupmap[$oldid])) {
                $newid = ($oldid == 0) ? 0 : $groupmap[$oldid];
                $fs->create_file_from_storedfile(['filearea' => 'specifictmp', 'itemid' => $newid], $file);
            }
        }
        $fs->delete_area_files($contextid, $component, 'specific');

        foreach ($fs->get_area_files($contextid, $component, 'specifictmp', false, 'id', false) as $file) {
            $fs->create_file_from_storedfile(['filearea' => 'specific'], $file);
        }
        $fs->delete_area_files($contextid, $component, 'specifictmp');
    }
}
