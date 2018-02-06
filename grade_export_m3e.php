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

require_once('export_lib.php');
require_once('grade_lib.php');

class grade_export_m3e extends grade_export_exportlib {

    public $plugin = 'm3e';

    public $showgroups;

    public $groupsort;

    /**
     * Constructor should set up all the private variables ready to be pulled
     * @param object $course
     * @param int $groupid id of selected group, 0 means all
     * @param stdClass $formdata The validated data from the grade export form.
     */
    public function __construct($course, $groupid, $formdata) {
        parent::__construct($course, $groupid, $formdata);

        // Overrides.
        $this->usercustomfields = true;

        $this->showgroups = $formdata->showgroups;
        $this->groupsort = $formdata->groupsort;

    }

    /**
     * To be implemented by child classes
     */
    public function print_grades() {
        global $CFG;
        require_once($CFG->dirroot.'/lib/excellib.class.php');

        $export_tracking = $this->track_exports();

        $strgrades = get_string('grades');

        // Calculate file name
        $shortname = format_string($this->course->shortname, true, array('context' => context_course::instance($this->course->id)));
        $downloadfilename = clean_filename("$shortname $strgrades.xls");
        // Creating a workbook
        $workbook = new MoodleExcelWorkbook("-");
        // Sending HTTP headers
        $workbook->send($downloadfilename);
        // Adding the worksheet
        $myxls = $workbook->add_worksheet($strgrades);

        // Print names of all the fields
        $profilefields = grade_helper::get_user_profile_fields($this->course->id, $this->usercustomfields);
        foreach ($profilefields as $id => $field) {
            $myxls->write_string(0, $id, $field->fullname);
        }
        $pos = count($profilefields);
        if (!$this->onlyactive) {
            $myxls->write_string(0, $pos++, get_string("suspended"));
        }

        if ($this->showgroups) {
            $myxls->write_string(0, $pos++,get_string("group"));
        }

        foreach ($this->columns as $grade_item) {
            foreach ($this->displaytype as $gradedisplayname => $gradedisplayconst) {
                $myxls->write_string(0, $pos++, $this->format_column_name($grade_item, false, $gradedisplayname));
            }
            // Add a column_feedback column
            if ($this->export_feedback) {
                $myxls->write_string(0, $pos++, $this->format_column_name($grade_item, true));
            }
        }
        // Last downloaded column header.
        $myxls->write_string(0, $pos++, get_string('timeexported', 'gradeexport_xls'));

        // Print all the lines of data.
        $i = 0;
        $geub = new m3e_grade_export_update_buffer();
        $gui = new m3e_graded_users_iterator($this->course, $this->columns, $this->groupid, 'lastname', 'ASC','firstname',
            'ASC', $this->showgroups, $this->groupsort);
        $gui->require_active_enrolment($this->onlyactive);
        $gui->allow_user_custom_fields($this->usercustomfields);
        $gui->init();
        while ($userdata = $gui->next_user()) {

            $user = $userdata->user;

            if(!$this->user_has_valid_value($userdata->grades, $this->valueselectionoperator, $this->valueselectionvalue)) {
                continue;
            }

            $i++;  // linenumber

            foreach ($profilefields as $id => $field) {
                $fieldvalue = grade_helper::get_user_field_value($user, $field);
                $myxls->write_string($i, $id, $fieldvalue);
            }
            $j = count($profilefields);
            if (!$this->onlyactive) {
                $issuspended = ($user->suspendedenrolment) ? get_string('yes') : '';
                $myxls->write_string($i, $j++, $issuspended);
            }

            if ($this->showgroups) {
                $myxls->write_string($i,$j++,$user->groupname);
            }

            foreach ($userdata->grades as $itemid => $grade) {
                if ($export_tracking) {
                    $status = $geub->track($grade);
                }
                foreach ($this->displaytype as $gradedisplayconst) {
                    $gradestr = $this->format_grade($grade, $gradedisplayconst);
                    if (is_numeric($gradestr)) {
                        $myxls->write_number($i, $j++, $gradestr);
                    } else {
                        $myxls->write_string($i, $j++, $gradestr);
                    }
                }
                // writing feedback if requested
                if ($this->export_feedback) {
                    $myxls->write_string($i, $j++, $this->format_feedback($userdata->feedbacks[$itemid]));
                }
            }
            // Time exported.
            $myxls->write_string($i, $j++, time());
        }
        $gui->close();
        $geub->close();

    /// Close the workbook
        $workbook->close();

        exit;
    }

    public function user_has_valid_value($grades, $valueselectionoperator, $valueselectionvalue) {

        $invalid = false;
        $valid = false;

        foreach($grades as $grade){
            $itemid = $grade->itemid;
            $value = $valueselectionvalue[$itemid] == 0 ? 1 : $valueselectionvalue[$itemid];
            if($value && $valueselectionoperator[$itemid]) {
                $gradestr = $this->format_grade($grade, 1);
                $gradeval = is_numeric($gradestr) ? floatval($gradestr) : 0;
                switch ($valueselectionoperator[$itemid]) {
                    case "greater":
                        if ($gradeval <= $valueselectionvalue[$itemid]) {
                            $invalid = true;
                        } else {
                            $valid = true;
                        }
                        break;
                    case "less":
                        if ($gradeval >= $valueselectionvalue[$itemid]) {
                            $invalid = true;
                        } else {
                            $valid = true;
                        }
                        break;
                    case "equal":
                        if ($gradeval != $valueselectionvalue[$itemid]) {
                            $invalid = true;
                        } else {
                            $valid = true;
                        }
                        break;
                }
                if ($invalid && $this->andor == "AND") {
                    return false;
                } else {
                    if ($valid && $this->andor == "OR") {
                        return true;
                    }
                }
            }
        }
        if (!$valid && $this->andor == "OR") {
            return false;
        } else {
            return true;
        }

    } // end function
}




