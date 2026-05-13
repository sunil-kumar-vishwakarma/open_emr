<?php

/*
 * Add or edit an event in the calendar.
 *
 * The event editor looks something like this:
 *
 * //------------------------------------------------------------//
 * // Category __________________V   O All day event             //
 * // Date     _____________ [?]     O Time     ___:___ __V      //
 * // Title    ___________________     duration ____ minutes     //
 * // Patient  _(Click_to_select)_                               //
 * // Provider __________________V   X Repeats  ______V ______V  //
 * // Status   __________________V     until    __________ [?]   //
 * // Comments ________________________________________________  //
 * //                                                            //
 * //       [Save]  [Find Available]  [Delete]  [Cancel]         //
 * //------------------------------------------------------------//
 *
 *
 * Copyright (C) 2005-2013 Rod Roark <rod@sunsetsystems.com>
 * Copyright (C) 2017 Brady Miller <brady.g.miller@gmail.com>
 * Copyright (C) 2019 Jerry Padgett <sjpadgett@gmail.com>
 * Copyright (C) 2021 Sherwin Gaddis <sherwingaddis@gmail.com>
 *
 * LICENSE: This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; either version 3
 * of the License, or (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://opensource.org/licenses/gpl-license.php>;.
 *
 * @package OpenEMR
 * @author Rod Roark <rod@sunsetsystems.com>
 * @author Brady Miller <brady.g.miller@gmail.com>
 * @author Jerry Padgett <sjpadgett@gmail.com>
 * @link http://www.open-emr.org
 */

require_once(__DIR__ . '/../../globals.php');
require_once($GLOBALS['srcdir'] . '/patient.inc');
require_once($GLOBALS['srcdir'] . '/forms.inc');
require_once($GLOBALS['srcdir'] . '/calendar.inc');
require_once($GLOBALS['srcdir'] . '/options.inc.php');
require_once($GLOBALS['srcdir'] . '/encounter_events.inc.php');
require_once($GLOBALS['srcdir'] . '/patient_tracker.inc.php');
require_once($GLOBALS['incdir'] . "/main/holidays/Holidays_Controller.php");
require_once($GLOBALS['srcdir'] . '/group.inc');
require_once('./zoom_functions.php');
require_once("../../balanceSheet.php");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Header;
use OpenEMR\Events\Appointments\AppointmentSetEvent;
use OpenEMR\Events\Appointments\AppointmentRenderEvent;

 //Check access control
if (!AclMain::aclCheckCore('patients', 'appt', '', array('write','wsome'))) {
    echo (new TwigContainer(null, $GLOBALS['kernel']))->getTwig()->render('core/unauthorized.html.twig', ['pageTitle' => xl("Edit/Add Event")]);
    exit;
}

/* Things that might be passed by our opener. */
$eid           = $_GET['eid'] ?? null; // only for existing events
$date          = $_GET['date'] ?? null;        // this and below only for new events
$userid        = $_GET['userid'] ?? null;
$default_catid = !empty($_GET['catid']) ? $_GET['catid'] : '5';

// form logic fails if not set to boolean
if (isset($_GET['group'])) {
    $_GET['group'] = $_GET['group'] == "true" ? true : false;
}
if (isset($_GET['prov'])) {
    $_GET['prov'] = $_GET['prov'] == "true" ? true : false;
}
$_POST['form_date'] = DateToYYYYMMDD($_POST['form_date'] ?? null);
$_POST['form_enddate'] = DateToYYYYMMDD($_POST['form_enddate'] ?? null);

if ($date) {
    $date = substr($date, 0, 4) . '-' . substr($date, 4, 2) . '-' . substr($date, 6);
} else {
    $date = date("Y-m-d");
}

$starttimem = '00';
if (isset($_GET['starttimem'])) {
    $starttimem = substr('00' . $_GET['starttimem'], -2);
}

if (isset($_GET['starttimeh'])) {
    $starttimeh = $_GET['starttimeh'];
    if ($GLOBALS['time_display_format']  == 1 && isset($_GET['startampm'])) {
        if ($_GET['startampm'] == '2' && $starttimeh < 12) {
            $starttimeh += 12;
        }
    }
} else {
    $starttimeh = date("G");
}
/* some defaults to start */
$startampm = '';
$info_msg = "";
$g_edit = AclMain::aclCheckCore("groups", "gcalendar", false, 'write');
$g_view = AclMain::aclCheckCore("groups", "gcalendar", false, 'view');


/**
 * @var EventDispatcherInterface $eventDispatcher
 */
$eventDispatcher = $GLOBALS['kernel']->getEventDispatcher();

?>
<!DOCTYPE html>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<?php Header::setupHeader(['common', 'datetime-picker', 'opener']); ?>
<title><?php echo $eid ? xlt('Edit') : xlt('Add New{{Event}}') ?> <?php echo xlt('Event');?></title>

<!-- validation library -->
<!--//Not lbf forms use the new validation, please make sure you have the corresponding values in the list Page validation-->
<?php
$use_validate_js = 1;
require_once($GLOBALS['srcdir'] . "/validation/validation_script.js.php");
//Gets validation rules from Page Validation list.
//Note that for technical reasons, we are bypassing the standard validateUsingPageRules() call.
$have_group_global_enabled = true;
if ((!$g_edit && !$g_view) || (!$GLOBALS['enable_group_therapy'])) {
    $_GET['group'] = false;
    $have_group_global_enabled = false;
}

if ($_GET['group'] == true) {
    //groups tab
    $collectthis = collectValidationPageRules("/interface/main/calendar/add_edit_event.php?group=true");
} elseif (!empty($_GET['prov'])) {
    //providers tab
    $collectthis = collectValidationPageRules("/interface/main/calendar/add_edit_event.php?prov=true");
} else { //patient tab
    $collectthis = collectValidationPageRules("/interface/main/calendar/add_edit_event.php");
}

if (empty($collectthis)) {
    $collectthis = "undefined";
} else {
    $collectthis = json_sanitize($collectthis[array_keys($collectthis)[0]]["rules"]);
}

$group_disabled = ($_GET['group'] && !$g_edit && $have_group_global_enabled ) ? ' disabled=true; ' : '';
if ($group_disabled) {
    echo '<script>$(function () {$("input").prop("disabled", true);$("select").prop("disabled", true);}) </script>';
}

function InsertEventFull($parent_event = null)
{
    global $new_multiple_value,$provider,$event_date,$duration,$recurrspec,$recurrdata,$starttime,$endtime,$locationspec;
    // =======================================
    // multi providers case
    // =======================================
    
    if (is_array($_POST['form_provider'])) {
        // obtain the next available unique key to group multiple providers around some event
        $q = sqlStatement("SELECT MAX(pc_multiple) as max FROM openemr_postcalendar_events");
        $max = sqlFetchArray($q);
        $new_multiple_value = $max['max'] + 1;

        $pc_eid = null;
        foreach ($_POST['form_provider'] as $provider) {
            $args = $_POST;
            // specify some special variables needed for the INSERT
            $args['new_multiple_value'] = $new_multiple_value;
            $args['form_provider'] = $provider;
            $args['event_date'] = $event_date;
            $args['duration'] = $duration * 60;
            $args['recurrspec'] = $recurrspec;
            $args['starttime'] = $starttime;
            $args['endtime'] = $endtime;
            $args['locationspec'] = $locationspec;
            $args['parent_event'] = $parent_event;
            $pc_eid_temp = InsertEvent($args);
            if ($pc_eid == null) {
                $pc_eid = $pc_eid_temp;
            }
        }

        return $pc_eid;


        // ====================================
        // single provider
        // ====================================
    } else {
        $args = $_POST;
        // specify some special variables needed for the INSERT
        $args['new_multiple_value'] = "";
        $args['recurrdata'] = $recurrdata;
        $args['event_date'] = $event_date;
        $args['duration'] = $duration * 60;
        $args['recurrspec'] = $recurrspec;
        $args['starttime'] = $starttime;
        $args['endtime'] = $endtime;
        $args['locationspec'] = $locationspec;
        $args['parent_event'] = $parent_event;
        $pc_eid = InsertEvent($args);
        return $pc_eid;
    }
}

function DOBandEncounter($pc_eid)
{
     global $event_date,$info_msg;
     // Save new DOB if it's there.
     $patient_dob = trim($_POST['form_dob'] ?? null);
     $tmph = $_POST['form_hour'] + 0;
     $tmpm = $_POST['form_minute'] + 0;
    if (!empty($_POST['form_ampm']) && ($_POST['form_ampm'] == '2' && $tmph < 12)) {
        $tmph += 12;
    }

     $appttime = "$tmph:$tmpm:00";

    if ($patient_dob && $_POST['form_pid']) {
        sqlStatement("UPDATE patient_data SET DOB = ? WHERE " .
                                "pid = ?", array($patient_dob,$_POST['form_pid']));
    }

    // Manage tracker status.
    // And auto-create a new encounter if appropriate.
    // if (!empty($_POST['form_pid'])) {
    //     $is_tracker = is_tracker_encounter_exist($event_date, $appttime, $_POST['form_pid'], $_GET['eid']);
    //     $is_checkin = is_checkin($_POST['form_apptstatus']);
    //     if (
    //         (int)$GLOBALS['auto_create_new_encounters']
    //         && $is_checkin == '1'
    //         && !$is_tracker
    //     ) {
    //         $encounter = todaysEncounterCheck($_POST['form_pid'], $event_date, $_POST['form_comments'], $_POST['facility'], $_POST['billing_facility'], $_POST['form_provider'], $_POST['form_category'], false, $pc_eid);
    //         if ($encounter) {
    //             $info_msg .= xl("New encounter created with id");
    //             $info_msg .= " $encounter";
    //         }

    //         # Capture the appt status and room number for patient tracker. This will map the encounter to it also.
    //         if (isset($GLOBALS['temporary-eid-for-manage-tracker']) || !empty($_GET['eid'])) {
    //             // Note that the temporary-eid-for-manage-tracker is used to capture the eid for new appointments and when separate a recurring
    //             // appointment. It is set in the InsertEvent() function. Note that in the case of spearating a recurrent appointment, the get eid
    //             // parameter is actually erroneous(is eid of the recurrent appt and not the new separated appt), so need to use the
    //             // temporary-eid-for-manage-tracker global instead.
    //             $temp_eid = (isset($GLOBALS['temporary-eid-for-manage-tracker'])) ? $GLOBALS['temporary-eid-for-manage-tracker'] : $_GET['eid'];
    //             manage_tracker_status($event_date, $appttime, $temp_eid, $_POST['form_pid'], $_SESSION["authUser"], $_POST['form_apptstatus'], $_POST['form_room'], $encounter);
    //         }
    //     } else {
    //         # Capture the appt status and room number for patient tracker.
    //         if (!empty($_GET['eid'])) {
    //             manage_tracker_status($event_date, $appttime, $_GET['eid'], $_POST['form_pid'], $_SESSION["authUser"], $_POST['form_apptstatus'], $_POST['form_room'], $is_tracker);
    //         }
    //     }
    // }

    // auto create encounter for therapy group
    // if (!empty($_POST['form_gid'])) {
    //     // status Took Place is the check in of therapy group
    //     if ($GLOBALS['auto_create_new_encounters'] && $event_date == date('Y-m-d') && $_POST['form_apptstatus'] == '=') {
    //         $encounter = todaysTherapyGroupEncounterCheck($_POST['form_gid'], $event_date, $_POST['form_comments'], $_POST['facility'], $_POST['billing_facility'], $_POST['form_provider'], $_POST['form_category'], false, $pc_eid);
    //         if ($encounter) {
    //             $info_msg .= xl("New group encounter created with id");
    //             $info_msg .= " $encounter";
    //         }
    //     }
    // }
}


 /*This function is used for setting the date of the first event when using the "day_every_week" repetition mechanism.
 When the 'start date' is not one of the days chosen for the repetition, the start date needs to be changed to the first
 occurrence of one of these set days. */
function setEventDate($start_date, $recurrence)
{
    $timestamp = strtotime($start_date);
    $day = date('w', $timestamp);
    //If the 'start date' is one of the set days
    if (in_array(($day + 1), explode(',', $recurrence))) {
        return $start_date;
    }

    //else: (we need to change start date to first occurrence of one of the set days)

    $new_date = getTheNextAppointment($start_date, $recurrence);

    return $new_date;
}

// EVENTS TO FACILITIES (lemonsoftware)
//(CHEMED) get facility name
// edit event case - if there is no association made, then insert one with the first facility
if ($eid) {
    $selfacil = '';
    $facility = sqlQuery("SELECT pc_facility, pc_multiple, pc_aid, facility.name
                            FROM openemr_postcalendar_events
                              LEFT JOIN facility ON (openemr_postcalendar_events.pc_facility = facility.id)
                              WHERE pc_eid = ?", array($eid));
        // if ( !$facility['pc_facility'] ) {
    if (is_array($facility) && !$facility['pc_facility']) {
        $qmin = sqlQuery("SELECT facility_id as minId, facility FROM users WHERE id = ?", array($facility['pc_aid']));
        $min  = $qmin['minId'];
        $min_name = $qmin['facility'];

        // multiple providers case
        if ($GLOBALS['select_multi_providers']) {
            $mul  = $facility['pc_multiple'];
            sqlStatement("UPDATE openemr_postcalendar_events SET pc_facility = ? WHERE pc_multiple = ?", array($min,$mul));
        }

        // EOS multiple

        sqlStatement("UPDATE openemr_postcalendar_events SET pc_facility = ? WHERE pc_eid = ?", array($min,$eid));
        $e2f = $min;
        $e2f_name = $min_name;
    } else {
          // not edit event
        if (!$facility['pc_facility'] && $_SESSION['pc_facility']) {
            $e2f = $_SESSION['pc_facility'];
        } elseif (!$facility['pc_facility'] && $_COOKIE['pc_facility'] && $GLOBALS['set_facility_cookie']) {
                $e2f = $_COOKIE['pc_facility'];
        } else {
            $e2f = $facility['pc_facility'];
            $e2f_name = $facility['name'];
        }
    }
}

// EOS E2F
//=============================================================================================================================
if (!empty($_POST['form_action']) && ($_POST['form_action'] == "duplicate" || $_POST['form_action'] == "save")) {
    // Compute start and end time strings to be saved.
    if ($_POST['form_allday']) {
        $tmph = 0;
        $tmpm = 0;
        $duration = 24 * 60;
    } else {
        $tmph = $_POST['form_hour'] + 0;
        $tmpm = $_POST['form_minute'] + 0;
        if (!empty($_POST['form_ampm']) && ($_POST['form_ampm'] == '2' && $tmph < 12)) {
            $tmph += 12;
        }

        $duration = abs($_POST['form_duration']); // fixes #395
    }

        $starttime = "$tmph:$tmpm:00";
        //
        $tmpm += $duration;
    while ($tmpm >= 60) {
        $tmpm -= 60;
        ++$tmph;
    }

        $endtime = "$tmph:$tmpm:00";

        // Set up working variables related to repeated events.
        $my_recurrtype = 0;
        $my_repeat_freq = 0 + ($_POST['form_repeat_freq'] ?? null);
        $my_repeat_type = 0 + ($_POST['form_repeat_type'] ?? null);
        $my_repeat_on_num  = 1;
        $my_repeat_on_day  = 0;
        $my_repeat_on_freq = 0;

         // the starting date of the event, pay attention with this value
         // when editing recurring events -- JRM Oct-08
         $event_date = $_POST['form_date'];

         //If used new recurrence mechanism of set days every week
    if (!empty($_POST['days_every_week'])) {
        $my_recurrtype = 3;
       //loop through checkboxes and insert encounter days into array
        $days_every_week_arr = array();
        for ($i = 1; $i <= 7; $i++) {
            if (!empty($_POST['day_' . $i])) {
                array_push($days_every_week_arr, $i);
            }
        }

        $my_repeat_freq = implode(",", $days_every_week_arr);
        $my_repeat_type = 6;
        $event_date = setEventDate($_POST['form_date'], $my_repeat_freq);
    } elseif (!empty($_POST['form_repeat'])) {
        $my_recurrtype = 1;
        if ($my_repeat_type > 4) {
            $my_recurrtype = 2;
            $time = strtotime($event_date);
            $my_repeat_on_day = 0 + date('w', $time);
            $my_repeat_on_freq = $my_repeat_freq;
            if ($my_repeat_type == 5) {
                $my_repeat_on_num = intval((date('j', $time) - 1) / 7) + 1;
            } else {
                // Last occurence of this weekday on the month
                $my_repeat_on_num = 5;
            }

            // Maybe not needed, but for consistency with postcalendar:
            $my_repeat_freq = 0;
            $my_repeat_type = 0;
        }
    }


        // Useless garbage that we must save.
        $locationspecs = array(
            "event_location" => "",
            "event_street1" => "",
            "event_street2" => "",
            "event_city" => "",
            "event_state" => "",
            "event_postal" => ""
                    );
        $locationspec = serialize($locationspecs);

        // capture the recurring specifications
        $recurrspec = array(
            "event_repeat_freq" => "0",
            "event_repeat_freq_type" => "0",
            "event_repeat_on_num" => "$my_repeat_on_num",
            "event_repeat_on_day" => "0",
            "event_repeat_on_freq" => "0",
            "exdate" => ""
        );
        $recurrdata = array(
            "event_repeat_freq" => "$my_repeat_freq",
            "event_repeat_freq_type" => "$my_repeat_type",
            "event_repeat_on_num" => "$my_repeat_on_num",
            "event_repeat_on_day" => "$my_repeat_on_day",
            "event_repeat_on_freq" => "$my_repeat_on_freq",
            "exdate" => $_POST['form_repeat_exdate']
        );

        //
        if ($my_recurrtype == 2) { // Added by epsdky 2016 (details in commit)
            if ($_POST['old_repeats'] == 2) {
                if ($_POST['rt2_flag2']) {
                    $recurrspec['rt2_pf_flag'] = "1";
                }
            } else {
                $recurrspec['rt2_pf_flag'] = "1";
            }
        } // End of addition by epsdky
        //
        // no recurr specs, this is used for adding a new non-recurring event
        $noRecurrspec = array(
            "event_repeat_freq" => "",
            "event_repeat_freq_type" => "",
            "event_repeat_on_num" => "1",
            "event_repeat_on_day" => "0",
            "event_repeat_on_freq" => "0",
            "exdate" => ""
        );
}

if (!empty($_POST['form_action']) && ($_POST['form_action'] == "duplicate")) {
    $eid = InsertEventFull();
    DOBandEncounter($eid);
}

// If we are saving, then save and close the window.
//
if (!empty($_POST['form_action']) && ($_POST['form_action'] == "save")) {
    /* =======================================================
     *                    UPDATE EVENTS
     * =====================================================*/
    if ($eid) {
        // what is multiple key around this $eid?
        $row = sqlQuery("SELECT pc_multiple FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));

        // ====================================
        // multiple providers
        // ====================================
        if ($GLOBALS['select_multi_providers'] && $row['pc_multiple']) {
            // obtain current list of providers regarding the multiple key
            $up = sqlStatement("SELECT pc_aid FROM openemr_postcalendar_events WHERE pc_multiple=?", array($row['pc_multiple']));
            while ($current = sqlFetchArray($up)) {
                $providers_current[] = $current['pc_aid'];
            }

            // get the new list of providers from the submitted form
            $providers_new = $_POST['form_provider'];

            // ===== Only current event of repeating series =====
            if ($_POST['recurr_affect'] == 'current') {
                // update all existing event records to exlude the current date
                foreach ($providers_current as $provider) {
                    // update the provider's original event
                    // get the original event's repeat specs
                    $origEvent = sqlQuery("SELECT pc_recurrspec FROM openemr_postcalendar_events " .
                    " WHERE pc_aid = ? AND pc_multiple=?", array($provider,$row['pc_multiple']));
                    $oldRecurrspec = unserialize($origEvent['pc_recurrspec'], ['allowed_classes' => false]);
                    $selected_date = date("Ymd", strtotime($_POST['selected_date']));
                    if ($oldRecurrspec['exdate'] != "") {
                        $oldRecurrspec['exdate'] .= "," . $selected_date;
                    } else {
                        $oldRecurrspec['exdate'] .= $selected_date;
                    }

                    // mod original event recur specs to exclude this date
                        sqlStatement("UPDATE openemr_postcalendar_events SET " .
                        " pc_recurrspec = ? " .
                        " WHERE pc_aid = ? AND pc_multiple=?", array(serialize($oldRecurrspec),$provider,$row['pc_multiple']));
                }

                // obtain the next available unique key to group multiple providers around some event
                $q = sqlStatement("SELECT MAX(pc_multiple) as max FROM openemr_postcalendar_events");
                $max = sqlFetchArray($q);
                $new_multiple_value = $max['max'] + 1;

                // insert a new event record for each provider selected on the form
                foreach ($providers_new as $provider) {
                    // insert a new event on this date with POST form data
                    $args = $_POST;
                    // specify some special variables needed for the INSERT
                    $args['new_multiple_value'] = $new_multiple_value;
                    $args['form_provider'] = $provider;
                    $args['event_date'] = $event_date;
                    $args['duration'] = $duration * 60;
                    // this event is forced to NOT REPEAT
                    $args['form_repeat'] = "0";
                    $args['days_every_week'] = "0";
                    $args['recurrspec'] = $noRecurrspec;
                    $args['form_enddate'] = "0000-00-00";
                    $args['starttime'] = $starttime;
                    $args['endtime'] = $endtime;
                    $args['locationspec'] = $locationspec;
                    InsertEvent($args);
                }
            } elseif ($_POST['recurr_affect'] == 'future') { // ===== Future Recurring events of a repeating series =====
                // update all existing event records to
                // stop recurring on this date-1
                $selected_date = date("Y-m-d", (strtotime($_POST['selected_date']) - 24 * 60 * 60));
                foreach ($providers_current as $provider) {
                    // In case of a change in the middle of the event
                    if (strcmp($_POST['event_start_date'], $_POST['selected_date']) != 0) {
                        // mod original event recur specs to end on this date
                        sqlStatement("UPDATE openemr_postcalendar_events SET " .
                        " pc_enddate = ? " .
                        " WHERE pc_aid = ? AND pc_multiple=?", array($selected_date, $provider, $row['pc_multiple']));
                    } else { // In case of a change in the event head
                        sqlStatement("DELETE FROM openemr_postcalendar_events " .
                        " WHERE pc_aid = ? AND pc_multiple=?", array($provider, $row['pc_multiple']));
                    }
                }

                // obtain the next available unique key to group multiple providers around some event
                $q = sqlStatement("SELECT MAX(pc_multiple) as max FROM openemr_postcalendar_events");
                $max = sqlFetchArray($q);
                $new_multiple_value = $max['max'] + 1;

                // insert a new event record for each provider selected on the form
                foreach ($providers_new as $provider) {
                    // insert a new event on this date with POST form data
                    $args = $_POST;
                    // specify some special variables needed for the INSERT
                    $args['new_multiple_value'] = $new_multiple_value;
                    $args['form_provider'] = $provider;
                    $args['event_date'] = $event_date;
                    $args['duration'] = $duration * 60;
                    $args['recurrspec'] = $recurrspec;
                    $args['starttime'] = $starttime;
                    $args['endtime'] = $endtime;
                    $args['locationspec'] = $locationspec;
                    InsertEvent($args);
                }
            } else {
                /* =================================================================== */
                // ===== a Single event or All events in a repeating series ==========
                /* =================================================================== */

                // this difference means that some providers from current was UNCHECKED
                // so we must delete this event for them
                $r1 = array_diff($providers_current, $providers_new);
                $old_eid = null;
                if (count($r1)) {
                    foreach ($r1 as $to_be_removed) {
                        if (!empty($_POST['form_gid'])) {
                            $old_eid =  sqlQuery("SELECT pc_eid FROM openemr_postcalendar_events WHERE pc_aid=? AND pc_multiple=?", array($to_be_removed,$row['pc_multiple']));
                        }
                        sqlQuery("DELETE FROM openemr_postcalendar_events WHERE pc_aid=? AND pc_multiple=?", array($to_be_removed,$row['pc_multiple']));
                    }
                }

                // perform a check to see if user changed event date
                // this is important when editing an existing recurring event
                // oct-08 JRM
                if ($_POST['form_date'] == $_POST['selected_date']) {
                    // user has NOT changed the start date of the event (and not recurrtype 3)
                    if ($my_recurrtype != 3) {
                        $event_date = $_POST['event_start_date'];
                    }
                }

                // this difference means that some providers were added
                // so we must insert this event for them
                $r2 = array_diff($providers_new, $providers_current);
                if (count($r2)) {
                    foreach ($r2 as $to_be_inserted) {
                        $args = $_POST;
                        // specify some special variables needed for the INSERT
                        $args['new_multiple_value'] = $row['pc_multiple'];
                        $args['form_provider'] = $to_be_inserted;
                        $args['event_date'] = $event_date;
                        $args['duration'] = $duration * 60;
                        $args['recurrspec'] = $recurrspec;
                        $args['starttime'] = $starttime;
                        $args['endtime'] = $endtime;
                        $args['locationspec'] = $locationspec;
                        $new_eid = InsertEvent($args);
                    }
                }

                if (!is_null($old_eid) && !empty($old_eid)) {
                   // update group encounter is connected to event.
                    sqlQuery("UPDATE form_groups_encounter SET appt_id = ? WHERE appt_id = ?", array($new_eid, $old_eid['pc_eid']));
                }

                // after the two diffs above, we must update for remaining providers
                // those who are intersected in $providers_current and $providers_new
                foreach ($_POST['form_provider'] as $provider) {
                    sqlStatement("UPDATE openemr_postcalendar_events SET " .
                    "pc_catid = '" . add_escape_custom($_POST['form_category']) . "', " .
                    "pc_pid = '" . add_escape_custom($_POST['form_pid']) . "', " .
                    "pc_title = '" . add_escape_custom($_POST['form_title']) . "', " .
                    "pc_time = NOW(), " .
                    "pc_hometext = '" . add_escape_custom($_POST['form_comments']) . "', " .
                    "pc_room = '" . add_escape_custom($_POST['form_room']) . "', " .
                    "pc_informant = '" . add_escape_custom($_SESSION['authUserID']) . "', " .
                    "pc_eventDate = '" . add_escape_custom($event_date) . "', " .
                    "pc_endDate = '" . add_escape_custom($_POST['form_enddate']) . "', " .
                    "pc_duration = '" . add_escape_custom(($duration * 60)) . "', " .
                    "pc_recurrtype = '" . add_escape_custom($my_recurrtype) . "', " .
                    "pc_recurrspec = '" . add_escape_custom(serialize($recurrspec)) . "', " .
                    "pc_startTime = '" . add_escape_custom($starttime) . "', " .
                    "pc_endTime = '" . add_escape_custom($endtime) . "', " .
                    "pc_alldayevent = '" . add_escape_custom($_POST['form_allday']) . "', " .
                    "pc_apptstatus = '" . add_escape_custom($_POST['form_apptstatus']) . "', "  .
                    "pc_prefcatid = '" . add_escape_custom($_POST['form_prefcat']) . "' ,"  .
		    "pc_facility = '" . add_escape_custom((int)$_POST['facility']) . "' ,"  . // FF stuff
		    "pc_video_channel = '" . add_escape_custom($_POST['form_video_channel']) . "' ,"  .
                    "pc_billing_location = '" . add_escape_custom((int)$_POST['billing_facility']) . "' ,"  .
                    "program = '" . add_escape_custom($_POST['form_program'] ?? '') . "' "  .
                    "WHERE pc_aid = '" . add_escape_custom($provider) . "' AND pc_multiple = '" . add_escape_custom($row['pc_multiple'])  . "'");
                    $appointmentStatus = add_escape_custom($_POST['form_apptstatus)']);
                    $eventData = sqlQuery("SELECT pc_pid FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
                    $pid = $eventData['pc_pid'];
                    if($appointmentStatus === "Arrived" || $appointmentStatus === "excuse"){
                        $fineStatus = "FINABLE";
                    } else{
                        $fineStatus = "UNFINABLE";
                    }
                    $refundStatus = true;
                    $deleteEncounter = false;
                    if($appointmentStatus === "Arrived"){
                        $refundStatus = false;
                    }
                    else {
                        $eventDetail = sqlQuery("SELECT pc_pid, pc_gid from openemr_postcalendar_events where pc_eid = ?", array($eid));
                        if($eventDetail && isset($eventDetail['pc_pid']) && !empty($eventDetail['pc_pid'])){
                            $deleteEncounter = true;
                        }
                    }
                    if($deleteEncounter){
                        $encounterResult = sqlQuery("SELECT encounter FROM encounter_tracker WHERE eid = ?", array($eid));
                        if($encounterResult && isset($encounterResult['encounter']) && !empty($encounterResult['encounter'])){
                            $encounterId = $encounterResult['encounter'];
                            sqlStatement("DELETE FROM form_encounter WHERE encounter = ?", array($encounterId));
                            sqlStatement("DELETE FROM encounter_tracker WHERE encounter = ?", array($encounterId));
                        }
                    }
                    createBalanceSheetEntry($pid, $eid, $fineStatus, $refundStatus, $appointmentStatus === '-');
                } // foreach
            }

            // ====================================
            // single provider
            // ====================================
        } elseif (!$row['pc_multiple']) {
            if ($GLOBALS['select_multi_providers']) {
                $prov = $_POST['form_provider'][0];
                $_POST['form_provider'] = $prov;
            } else {
                $prov =  $_POST['form_provider'];
            }

            if ($_POST['recurr_affect'] == 'current') {
                // get the original event's repeat specs
               $updateResponse = sqlStatement("UPDATE openemr_postcalendar_events SET " .
                "pc_catid = '" . add_escape_custom($_POST['form_category']) . "', " .
                "pc_aid = '" . add_escape_custom($prov) . "', " .
                "pc_pid = '" . add_escape_custom($_POST['form_pid']) . "', " .
                "pc_title = '" . add_escape_custom($_POST['form_title']) . "', " .
                "pc_time = NOW(), " .
                "pc_hometext = '" . add_escape_custom($_POST['form_comments']) . "', " .
                "pc_room = '" . add_escape_custom($_POST['form_room']) . "', " .
                "pc_informant = '" . add_escape_custom($_SESSION['authUserID']) . "', " .
                "pc_eventDate = '" . add_escape_custom($event_date) . "', " .
                "pc_endDate = '" . add_escape_custom($_POST['form_enddate']) . "', " .
                "pc_duration = '" . add_escape_custom(($duration * 60)) . "', " .
                "pc_startTime = '" . add_escape_custom($starttime) . "', " .
                "pc_endTime = '" . add_escape_custom($endtime) . "', " .
                "pc_alldayevent = '" . add_escape_custom($_POST['form_allday']) . "', " .
                "pc_apptstatus = '" . add_escape_custom($_POST['form_apptstatus']) . "', "  .
                "pc_prefcatid = '" . add_escape_custom($_POST['form_prefcat']) . "' ,"  .
		"pc_facility = '" . add_escape_custom((int)$_POST['facility']) . "' ,"  . // FF stuff
		"pc_video_channel = '" . add_escape_custom($_POST['form_video_channel']) . "' ,"  .
                "pc_billing_location = '" . add_escape_custom((int)$_POST['billing_facility']) . "' ,"  .
                "program = '" . add_escape_custom($_POST['form_program'] ?? '') . "' "  .
		"WHERE pc_eid = '" . add_escape_custom($eid) . "'");
                $appointmentStatus = add_escape_custom($_POST['form_apptstatus']);
                $eventData = sqlQuery("SELECT pc_pid FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
                $pid = $eventData['pc_pid'];
                if ($appointmentStatus === "Arrived" || $appointmentStatus === "excuse") {
                    $fineStatus = "UNFINABLE";
                } else {
                    $fineStatus = "FINABLE";
                }
                $refundStatus = true;
                $deleteEncounter = false;
                if($appointmentStatus === "Arrived"){
                    $refundStatus = false;
                }
                else {
                    $eventDetail = sqlQuery("SELECT pc_pid, pc_gid from openemr_postcalendar_events where pc_eid = ?", array($eid));
                    if($eventDetail && isset($eventDetail['pc_pid']) && !empty($eventDetail['pc_pid'])){
                        $deleteEncounter = true;
                    }
                }
                if($deleteEncounter){
                    $encounterResult = sqlQuery("SELECT encounter FROM encounter_tracker WHERE eid = ?", array($eid));
                    if($encounterResult && isset($encounterResult['encounter']) && !empty($encounterResult['encounter'])){
                        $encounterId = $encounterResult['encounter'];
                        sqlStatement("DELETE FROM form_encounter WHERE encounter = ?", array($encounterId));
                        sqlStatement("DELETE FROM encounter_tracker WHERE encounter = ?", array($encounterId));
                    }
                }
                createBalanceSheetEntry($pid, $eid, $fineStatus, $refundStatus, $appointmentStatus === '-');
                
                // InsertEvent($args);
            } elseif ($_POST['recurr_affect'] == 'future') {
                $origEvent = sqlQuery("SELECT parent_event FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
                $parent_event = $origEvent['parent_event'];
                if($parent_event == 0) {
                    $parent_event = $eid;
                }
                DeleteFutureEvents($eid);
                InsertEventFull($parent_event);
	    } else {
        // perform a check to see if user changed event date
        // this is important when editing an existing recurring event
        // oct-08 JRM
                if ($_POST['form_date'] == $_POST['selected_date']) {
                    // user has NOT changed the start date of the event (and not recurrtype 3)
                    if ($my_recurrtype != 3) {
                        $event_date = $_POST['event_start_date'];
                    }
                }

		//@author Zeoner <services@zeoner.com>
		//Check the old video channel not equals to zoom and update
		$getOldMeeting = sqlQuery("select pc_video_channel from openemr_postcalendar_events where pc_eid = ?", [$eid]);
		// if($_POST['form_video_channel'] == 'zoom' && $getOldMeeting['pc_video_channel'] != 'zoom')
		// 	zoom_meeting($eid);

		// For group theraphy update notes as document and save it document category
		if($_POST['form_gid'] != '' && $_POST['form_comments'] != ''){
			createDocument($_POST['form_comments'], 'comments', $eid, $_POST['form_gid']);	
		}


                // mod the SINGLE event or ALL EVENTS in a repeating series
                // simple provider case
                sqlStatement("UPDATE openemr_postcalendar_events SET " .
                "pc_catid = '" . add_escape_custom($_POST['form_category']) . "', " .
                "pc_aid = '" . add_escape_custom($prov) . "', " .
                "pc_pid = '" . add_escape_custom($_POST['form_pid']) . "', " .
                "pc_title = '" . add_escape_custom($_POST['form_title']) . "', " .
                "pc_time = NOW(), " .
                "pc_hometext = '" . add_escape_custom($_POST['form_comments']) . "', " .
                "pc_room = '" . add_escape_custom($_POST['form_room']) . "', " .
                "pc_informant = '" . add_escape_custom($_SESSION['authUserID']) . "', " .
                "pc_eventDate = '" . add_escape_custom($event_date) . "', " .
                "pc_endDate = '" . add_escape_custom($_POST['form_enddate']) . "', " .
                "pc_duration = '" . add_escape_custom(($duration * 60)) . "', " .
                "pc_recurrtype = '" . add_escape_custom($my_recurrtype) . "', " .
                "pc_recurrspec = '" . add_escape_custom(serialize($recurrspec)) . "', " .
                "pc_startTime = '" . add_escape_custom($starttime) . "', " .
                "pc_endTime = '" . add_escape_custom($endtime) . "', " .
                "pc_alldayevent = '" . add_escape_custom($_POST['form_allday']) . "', " .
                "pc_apptstatus = '" . add_escape_custom($_POST['form_apptstatus']) . "', "  .
                "pc_prefcatid = '" . add_escape_custom($_POST['form_prefcat']) . "' ,"  .
		"pc_facility = '" . add_escape_custom((int)$_POST['facility']) . "' ,"  . // FF stuff
		"pc_video_channel = '" . add_escape_custom($_POST['form_video_channel']) . "' ,"  .
                "pc_billing_location = '" . add_escape_custom((int)$_POST['billing_facility']) . "' ,"  .
                "program = '" . add_escape_custom($_POST['form_program'] ?? '') . "' "  .
		"WHERE pc_eid = '" . add_escape_custom($eid) . "'");
                $appointmentStatus = add_escape_custom($_POST['form_apptstatus']);
                $eventData = sqlQuery("SELECT pc_pid FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
                $pid = $eventData['pc_pid'];
                if ($appointmentStatus === "Arrived" || $appointmentStatus === "excuse") {
                    $fineStatus = "UNFINABLE";
                } else {
                    $fineStatus = "FINABLE";
                }
                $refundStatus = true;
                $deleteEncounter = false;
                if($appointmentStatus === "Arrived"){
                    $refundStatus = false;
                }
                else {
                    $eventDetail = sqlQuery("SELECT pc_pid, pc_gid from openemr_postcalendar_events where pc_eid = ?", array($eid));
                    if($eventDetail && isset($eventDetail['pc_pid']) && !empty($eventDetail['pc_pid'])){
                        $deleteEncounter = true;
                    }
                }
                if($deleteEncounter){
                    $encounterResult = sqlQuery("SELECT encounter FROM encounter_tracker WHERE eid = ?", array($eid));
                    if($encounterResult && isset($encounterResult['encounter']) && !empty($encounterResult['encounter'])){
                        $encounterId = $encounterResult['encounter'];
                        sqlStatement("DELETE FROM form_encounter WHERE encounter = ?", array($encounterId));
                        sqlStatement("DELETE FROM encounter_tracker WHERE encounter = ?", array($encounterId));
                    }
                }
                createBalanceSheetEntry($pid, $eid, $fineStatus, $refundStatus, $appointmentStatus === '-');
            }
        }

        // =======================================
        // end Update Multi providers case
        // =======================================

        // EVENTS TO FACILITIES
        $e2f = (int)$eid;
        //Tell subscribers that a new multi appointment has been set
        $patientAppointmentSetEvent = new AppointmentSetEvent($_POST);
        $patientAppointmentSetEvent->eid = $e2f;  //setting the appointment id to an object
        $eventDispatcher->dispatch(AppointmentSetEvent::EVENT_HANDLE, $patientAppointmentSetEvent, 10);
    } else {
        /* =======================================================
     *                    INSERT NEW EVENT(S)
     * ======================================================*/

	$eid = InsertEventFull();
	// Create zoom meeting
	if($_POST['form_video_channel'] == 'zoom')
		zoom_meeting($eid);
	else if($_POST['form_video_channel'] == 'google')
		google_meeting($eid);
        //Tell subscribers that a new single appointment has been set
        $patientAppointmentSetEvent = new AppointmentSetEvent($_POST);
        $patientAppointmentSetEvent->eid = $eid;  //setting the appointment id to an object
        $eventDispatcher->dispatch(AppointmentSetEvent::EVENT_HANDLE, $patientAppointmentSetEvent, 10);
    }

        // done with EVENT insert/update statements

        DOBandEncounter(isset($eid) ? $eid : null);
} elseif (!empty($_POST['form_action']) && ($_POST['form_action'] == "delete")) { //    DELETE EVENT(s)
    // =======================================
    //  multi providers event
    // =======================================
    if ($GLOBALS['select_multi_providers']) {
        // what is multiple key around this $eid?
        $row = sqlQuery("SELECT pc_multiple FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));

        // obtain current list of providers regarding the multiple key
        $providers_current = array();
        $up = sqlStatement("SELECT pc_aid FROM openemr_postcalendar_events WHERE pc_multiple=?", array($row['pc_multiple']));
        while ($current = sqlFetchArray($up)) {
            $providers_current[] = $current['pc_aid'];
        }

        // establish a WHERE clause
        if ($row['pc_multiple']) {
            $whereClause = "pc_multiple = '{$row['pc_multiple']}'";
        } else {
            $whereClause = "pc_eid = '$eid'";
        }

        if ($_POST['recurr_affect'] == 'current') {
            // update all existing event records to exlude the current date
            // foreach ($providers_current as $provider) {
            //     // update the provider's original event
            //     // get the original event's repeat specs
            //     $origEvent = sqlQuery("SELECT pc_recurrspec FROM openemr_postcalendar_events " .
            //     " WHERE pc_aid <=> ? AND pc_multiple=?", array($provider,$row['pc_multiple']));
            //     $oldRecurrspec = unserialize($origEvent['pc_recurrspec'], ['allowed_classes' => false]);
            //     $selected_date = date("Y-m-d", strtotime($_POST['selected_date']));
            //     if ($oldRecurrspec['exdate'] != "") {
            //         $oldRecurrspec['exdate'] .= "," . $selected_date;
            //     } else {
            //             $oldRecurrspec['exdate'] .= $selected_date;
            //     }

            //     // mod original event recur specs to exclude this date
            //         sqlStatement("UPDATE openemr_postcalendar_events SET " .
            //         " pc_recurrspec = ? " .
            //         " WHERE " . $whereClause, array(serialize($oldRecurrspec)));
            // }
            DeleteEvent($eid);
        } elseif ($_POST['recurr_affect'] == 'future') {
            // update all existing event records to stop recurring on this date-1
            // $selected_date = date("Y-m-d", (strtotime($_POST['selected_date']) - 24 * 60 * 60));
            // foreach ($providers_current as $provider) {
            //     // In case of a change in the middle of the event
            //     if (strcmp($_POST['event_start_date'], $_POST['selected_date']) != 0) {
            //         // update the provider's original event
            //         sqlStatement("UPDATE openemr_postcalendar_events SET " .
            //         " pc_enddate = ? " .
            //         " WHERE " . $whereClause, array($selected_date));
            //     } else { // In case of a change in the event head
            //         sqlStatement("DELETE FROM openemr_postcalendar_events WHERE " . $whereClause);
            //     }
            // }
            DeleteFutureEvents($eid);
        } else {
            // really delete the event from the database
            sqlStatement("DELETE FROM openemr_postcalendar_events WHERE " . $whereClause);
        }
    } else { //  single provider event
        if ($_POST['recurr_affect'] == 'current') {
            // mod original event recur specs to exclude this date
            // get the original event's repeat specs
            // $origEvent = sqlQuery("SELECT pc_recurrspec FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
            // $oldRecurrspec = unserialize($origEvent['pc_recurrspec'], ['allowed_classes' => false]);
            // $selected_date = date("Ymd", strtotime($_POST['selected_date']));
            // if ($oldRecurrspec['exdate'] != "") {
            //     $oldRecurrspec['exdate'] .= "," . $selected_date;
            // } else {
            //     $oldRecurrspec['exdate'] .= $selected_date;
            // }

            //     sqlStatement("UPDATE openemr_postcalendar_events SET " .
            //     " pc_recurrspec = ? " .
            //     " WHERE pc_eid = ?", array(serialize($oldRecurrspec),$eid));
            DeleteEvent($eid);
        } elseif ($_POST['recurr_affect'] == 'future') {
            // mod original event to stop recurring on this date-1
            // $selected_date = date("Ymd", (strtotime($_POST['selected_date']) - 24 * 60 * 60));
            // sqlStatement("UPDATE openemr_postcalendar_events SET " .
            //     " pc_enddate = ? " .
            //     " WHERE pc_eid = ?", array($selected_date,$eid));
            DeleteFutureEvents($eid);
        } else {
            // fully delete the event from the database
            sqlStatement("DELETE FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
        }
    }
}

if (!empty($_POST['form_action'])) {
    // Close this window and refresh the calendar (or the patient_tracker) display.
    echo "<html>\n<body>\n<script>\n";
    if ($info_msg) {
        echo " alert('" . addslashes($info_msg) . "');\n";
    }
    echo " if (opener && !opener.closed && opener.refreshme) {\n " .
      "  opener.refreshme();\n " . // This is for standard calendar page refresh
      " } else {\n " .
      " if(window.opener.pattrk){" .
     "  window.opener.pattrk.submit()\n " . // This is for patient flow board page refresh}
      " }};\n";
    echo " dlgclose();\n";
    echo "</script>\n</body>\n</html>\n";

    exit();
}
    $repeats = 0; // if the event repeats
    $repeattype = '0';
    $repeatfreq = '0';
    $patientid = '';
if (!empty($_REQUEST['patientid'])) {
    $patientid = $_REQUEST['patientid'];
} elseif (!empty($_SESSION['pid'])) {
    $patientid = ($_SESSION['pid']);
}
    $patientname = null;
    $patienttitle = array();
    $pcroom = "";
    $hometext = "";
    $row = array();
    $informant = "";
    $groupid = '';
if (!empty($_REQUEST['groupid'])) {
    $groupid = $_REQUEST['groupid'];
}
    $groupname = null;
    $group_statuses = getGroupStatuses();

    //Get program options from list_options
    $program_options = array();
    $prog_res = sqlStatement("SELECT option_id, title FROM list_options WHERE list_id = 'ABS_Programs' AND activity = 1 ORDER BY seq");
    while ($row_prog = sqlFetchArray($prog_res)) {
        $program_options[] = $row_prog;
    }

 // If we are editing an existing event, then get its data.
if ($eid) {
    // $row = sqlQuery("SELECT * FROM openemr_postcalendar_events WHERE pc_eid = $eid");

    $row = sqlQuery("SELECT e.*, u.fname, u.mname, u.lname " .
      "FROM openemr_postcalendar_events AS e " .
      "LEFT OUTER JOIN users AS u ON u.id = e.pc_informant " .
      "WHERE pc_eid = ?", array($eid));
    $informant = $row['fname'] . ' ' . $row['mname'] . ' ' . $row['lname'];

    // instead of using the event's starting date, keep what has been provided
    // via the GET array, see the top of this file
    if (empty($_GET['date'])) {
        $date = $row['pc_eventDate'];
    }

    $eventstartdate = $row['pc_eventDate']; // for repeating event stuff - JRM Oct-08
    $userid = $row['pc_aid'];
    $patientid = $row['pc_pid'];
    $groupid = $row['pc_gid'];
    $current_program = $row['program'] ?? '';
    $starttimeh = substr($row['pc_startTime'], 0, 2) + 0;
    $starttimem = substr($row['pc_startTime'], 3, 2);
    $repeats = $row['recurr_event'];
    $multiple_value = $row['pc_multiple'];
    $is_synced = isset($row['synced']) && $row['synced'] == 1;
    
    $attendanceQuery = "SELECT pid, status FROM event_attendance WHERE eid = ? GROUP BY eid";
    $attendanceRes = sqlStatement($attendanceQuery, [$eid]);
    for ($iter = 0; $record = sqlFetchArray($attendanceRes); $iter++) {
        $attendanceData[$iter] = $record;
    }
    // $attendedPids = !empty($attendanceData['pids']) ? explode(',', $attendanceData['pids']) : [];
    $trackingData = sqlQuery("SELECT * FROM encounter_tracker WHERE eid = ?", [$eid] );
    $encounterId = $trackingData['encounter'];
    $formEncounter = isset($groupid) && $groupid !== '0' ? sqlQuery("SELECT * FROM form_groups_encounter WHERE encounter = ? ", [$encounterId]) : sqlQuery("SELECT * FROM form_encounter WHERE encounter = ?", [$encounterId] );
    $formId = $formEncounter['id'];
    if(isset($formId) && isset($encounterId)){
        $attendanceForm = sqlQuery("SELECT * FROM form_group_attendance WHERE encounter_id = ?", [$encounterId]);
    }
    // error_log( '$trackingData');
    // error_log( json_encode($trackingData));
    // error_log($encounterId);

    // parse out the repeating data, if any
    $rspecs = unserialize($row['pc_recurrspec'], ['allowed_classes' => false]); // extract recurring data
    $repeattype = $rspecs['event_repeat_freq_type'];
    $repeatfreq = $rspecs['event_repeat_freq'];
    $repeatexdate = $rspecs['exdate']; // repeating date exceptions

    // Adjustments for repeat type 2, a particular weekday of the month.
    if ($repeats == 2) {
            $repeatfreq = $rspecs['event_repeat_on_freq'];
        if ($rspecs['event_repeat_on_num'] < 5) {
            $repeattype = 5;
        } else {
             $repeattype = 6;
        }
    }

    $recurrence_end_date = ($row['pc_endDate'] && $row['pc_endDate'] != '0000-00-00') ? $row['pc_endDate'] : null;
    $pcroom = $row['pc_room'];
    $hometext = $row['pc_hometext'];
    if (substr($hometext, 0, 6) == ':text:') {
        $hometext = substr($hometext, 6);
    }
} else {
      // a NEW event
      $eventstartdate = $date; // for repeating event stuff - JRM Oct-08
      $is_synced = false; // New events are not synced yet

      //-------------------------------------
      //(CHEMED)
      //Set default facility for a new event based on the given 'userid'
    if ($userid) {
        if ($_SESSION['pc_facility']) {
            $pref_facility = sqlFetchArray(sqlStatement(
                "
		        SELECT f.id as facility_id,
		        f.name as facility
		        FROM facility f
		        WHERE f.id = ?
	          ",
                array($_SESSION['pc_facility'])
            ));
        } else {
            $pref_facility = sqlFetchArray(sqlStatement("
            SELECT u.facility_id,
	          f.name as facility
            FROM users u
            LEFT JOIN facility f on (u.facility_id = f.id)
            WHERE u.id = ?
            ", array($userid)));
        }
         $e2f = $pref_facility['facility_id'];
         $e2f_name = $pref_facility['facility'];
    }
}

$showAddEncounterButton = false;
$showAddGroupEncounterButton = false;
if ($groupid && $groupid !== '0') {
    // Group event
    if (!$trackingData || !$encounterId || !$formId) {
        $showAddGroupEncounterButton = true;
    }
} else {
    // Patient event
    if (!$trackingData || !$encounterId || !$formId) {
        $showAddEncounterButton = true;
    }
}

 // If we have a patient ID, get the name and phone numbers to display.
if ($patientid) {
    $prow = sqlQuery("SELECT lname, fname, phone_home, phone_biz, DOB " .
     "FROM patient_data WHERE pid = ?", array($patientid));
    $patientname = $prow['lname'] . ", " . $prow['fname'];
    if ($prow['phone_home']) {
        $patienttitle['phone_home'] = xl("Home Phone") . ": " . $prow['phone_home'];
    }

    if ($prow['phone_biz']) {
        $patienttitle['phone_biz'] = xl("Work Phone") . ": " . $prow['phone_biz'];
    }
    
    // Get primary insurance name
    $insurance_name = '';
    $ins_data = sqlQuery("SELECT id.provider, ic.name FROM insurance_data AS id " .
        "LEFT JOIN insurance_companies AS ic ON ic.id = id.provider " .
        "WHERE id.pid = ? AND id.type = 'primary' AND id.provider > 0 " .
        "ORDER BY id.date DESC LIMIT 1", array($patientid));
    if ($ins_data && !empty($ins_data['name'])) {
        $insurance_name = $ins_data['name'];
        $patienttitle['insurance'] = xl("Insurance") . ": " . $insurance_name;
    }
}

 // If we have a group id, get group data
if ($groupid) {
    $group_data = getGroup($groupid);
    $groupname = $group_data['group_name'];
    $group_end_date = $group_data['group_end_date'];
    if (!$recurrence_end_date && $group_end_date && $group_end_date != '0000-00-00') {
        $recurrence_end_date = $group_end_date;// If there is no recurr end date get group's end date as default (only if group has an end date)
    }
}

 // Get the providers list.
    $ures = sqlStatement("SELECT id, username, fname, lname FROM users WHERE " .
    "authorized != 0 AND active = 1 ORDER BY lname, fname");

 // Get event categories.
    $cres = sqlStatement("SELECT pc_catid, pc_catname, pc_recurrtype, pc_duration, pc_end_all_day " .
    "FROM openemr_postcalendar_categories where pc_active = 1 ORDER BY pc_seq");

 // Fix up the time format for AM/PM.
    $startampm = '1';
    if ($starttimeh >= 12) { // p.m. starts at noon and not 12:01
        $startampm = '2';
        if ($starttimeh > 12 && $GLOBALS['time_display_format'] == 1) {
            $starttimeh -= 12;
        }
    }

    ?>
<script>
    var blockAppointmentChangeEvent = true;
    var currentEncounterId = null; // Track if encounter exists for this event
    var hasEncounterPermission = <?php echo AclMain::aclCheckForm('newpatient', '', array('write', 'addonly')) ? 'true' : 'false'; ?>;
    var groupid = <?php echo isset($groupid) ? (int)$groupid : '0'; ?>;
    var patientid = <?php echo isset($patientid) ? (int)$patientid : '0'; ?>;
    var eid = <?php echo isset($eid) ? (int)$eid : '0'; ?>;
    <?php
    // Get the option_id for "Arrived" status (patient appointments)
    $arrivedStatus = sqlQuery("SELECT option_id FROM list_options WHERE list_id = 'apptstat' AND title LIKE '%Arrived%' AND activity = 1 LIMIT 1");
    $arrivedStatusValue = $arrivedStatus ? $arrivedStatus['option_id'] : 'Arrived';
    
    // Get the option_id for "Took Place" status (group appointments)E
    $tookPlaceStatus = sqlQuery("SELECT option_id FROM list_options WHERE list_id = 'groupstat' AND (title LIKE '%Took Place%' OR title LIKE '%took%') AND activity = 1 LIMIT 1");
    $tookPlaceStatusValue = $tookPlaceStatus ? $tookPlaceStatus['option_id'] : 'tookPlace';
    ?>
    var arrivedStatusValue = <?php echo json_encode($arrivedStatusValue); ?>;
    var tookPlaceStatusValue = <?php echo json_encode($tookPlaceStatusValue); ?>;
    // Function to update encounter button states
    function updateEncounterButtonsState() {
        const addEncounterBtn = document.getElementById('addEncounterBtn');
        const addGroupEncounterBtn = document.getElementById('addGroupEncounterBtn');
        const hasEncounter = currentEncounterId !== null && currentEncounterId !== undefined;
        
        if (addEncounterBtn) {
            // Disable if encounter exists, or if status is not "Arrived"
            const apptStatusDropdown = document.querySelector('select[name="form_apptstatus"]');
            const statusValue = apptStatusDropdown ? apptStatusDropdown.value : '';
            addEncounterBtn.disabled = hasEncounter || statusValue !== arrivedStatusValue;
        }
        
        if (addGroupEncounterBtn) {
            // Disable if encounter exists, or if status is not "Took Place"
            const apptStatusDropdown = document.querySelector('select[name="form_apptstatus"]');
            const statusValue = apptStatusDropdown ? apptStatusDropdown.value : '';
            addGroupEncounterBtn.disabled = hasEncounter || statusValue !== tookPlaceStatusValue;
        }
    }

    // Check if encounter exists for this event
    <?php if ($eid) { ?>
    async function checkExistingEncounter() {
        let url;
        if (groupid && groupid !== 0) {
            // Group encounter
            url = `/bsemr/interface/forms/groupEncounterAPI/get.php?group_id=${groupid}&eid=${eid}`;
        } else if (patientid && patientid !== 0) {
            // Patient encounter
            url = `/bsemr/interface/forms/patientEncounterAPI/get.php?eid=${eid}`;
        } else {
            // Unknown type
            return false;
        }
        try {
            const response = await fetch(url, {
                method: 'GET',
                credentials: 'include'
            });
            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    currentEncounterId = data.data.id;
                    updateEncounterButtonsState();
                    return true;
                }
            }
        } catch (error) {
            console.error('Error checking existing encounter:', error);
        }
        updateEncounterButtonsState();
        return false;
    }
    // Check for existing encounter on page load
    checkExistingEncounter();
    <?php } ?>

    function openGroupAttendance() {
        console.log("Opening Group Attendance");
        <?php
        if (!(isset($formId))) {
            echo ("alert('Encounter Form not found for this event. Please ensure you have the correct form.');");
        }
        ?>
        let iframe = document.getElementById('attendancePopup');
        iframe = document.createElement('iframe');
        iframe.id = 'attendancePopup';
        <?php
        if (isset($formId)) {
            echo ("iframe.src = '/bsemr/interface/patient_file/encounter/view_form.php?id=" . $formId . "&formname=newpatient&iframeMode=true';");
        }
        ?>

        iframe.style.display = 'block';
        iframe.style.width = '100%';
        iframe.style.height = '800px';
        iframe.style.border = '1px solid #ccc';
        iframe.style.marginTop = '15px';

        // Add iframe after the form group div
        // this.closest('.col-sm.form-group').insertAdjacentElement('afterend', iframe);
    }

    function closeEncounterPopup() {
        console.log("Closing Encounter Popup");
        document.getElementById("encounterPopup")?.remove();
    }

    function submitEventForm() {
        console.log("Function is called");
        const saveButton = document.getElementById('form_save');
        console.log("The form: ");
        console.log(saveButton);
        if (saveButton) {
            console.log("Submitting the form");
            saveButton.click();
        }
    }

    function cancelEncounterPopup() {
        console.log("Going too Good");
        closeEncounterPopup();
        const apptStatusDropdown = document.querySelector('select[name="form_apptstatus"]');
        apptStatusDropdown.value = '-';
    }

    // Function to show encounter modal
    function showEncounterModal(isUpdate = false) {
        // Remove any existing modal
        const existingModal = document.getElementById('encounterModal');
        if (existingModal) existingModal.remove();

        // Get form data
        const category = document.getElementById('form_category').value;
        const provider = document.querySelector('select[name="form_provider"]').value;
        const eventDate = document.getElementById('form_date').value;
        const patientId = document.querySelector('input[name="form_pid"]').value;
        
        // Get time components
        const eventHour = document.querySelector('input[name="form_hour"]').value;
        const eventMinute = document.querySelector('input[name="form_minute"]').value;
        const ampm = document.querySelector('select[name="form_ampm"]')?.value;
        
        // Create datetime string - match the original PHP logic exactly
        let hour = parseInt(eventHour);
        let minute = parseInt(eventMinute);
        
        // Convert to 24-hour format - same logic as original PHP code
        if (ampm && ampm == '2' && hour < 12) {
            hour += 12;
        }
        
        const formattedHour = hour.toString().padStart(2, '0');
        const formattedMinute = minute.toString().padStart(2, '0');
        const encounterDateTime = `${eventDate} ${formattedHour}:${formattedMinute}:00`;

        // Create modal
        const modal = document.createElement('div');
        modal.id = 'encounterModal';
        modal.style.position = 'fixed';
        modal.style.top = '0';
        modal.style.left = '0';
        modal.style.width = '100vw';
        modal.style.height = '100vh';
        modal.style.background = 'rgba(0,0,0,0.5)';
        modal.style.display = 'flex';
        modal.style.alignItems = 'center';
        modal.style.justifyContent = 'center';
        modal.style.zIndex = '9999';

        const content = document.createElement('div');
        content.style.background = '#fff';
        content.style.padding = '24px';
        content.style.borderRadius = '8px';
        content.style.maxWidth = '600px';
        content.style.maxHeight = '80vh';
        content.style.overflow = 'auto';
        content.style.width = '100%';

        const title = isUpdate ? 'Update Patient Encounter' : 'Add Patient Encounter';
        content.innerHTML = `
            <h3>${title}</h3>
            <form id="encounterForm">
                <div class="form-group">
                    <label for="encounterReason">Reason for Visit:</label>
                    <textarea name="reason" id="encounterReason" class="form-control" cols="80" rows="4" required></textarea>
                </div>
                <div class="form-group mt-3">
                    <button type="submit" class="btn btn-primary">${isUpdate ? 'Update' : 'Save'} Encounter</button>
                    <button type="button" class="btn btn-secondary ml-2" onclick="closeEncounterModal()">Cancel</button>
                </div>
            </form>
        `;

        // Add event listener for form submission
        const form = content.querySelector('#encounterForm');
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const reason = document.getElementById('encounterReason').value;
            
            try {
                const apiData = {
                    pid: patientId,
                    date: encounterDateTime,
                    reason: reason,
                    pc_catid: category,
                    provider_id: provider,
                    create_patient_tracker: true,
                    eid: <?php echo isset($eid) ? $eid : 'null'; ?>
                };

                console.log('Sending encounter data:', apiData);
                console.log('Original time components:', { eventHour, eventMinute, ampm });
                console.log('Formatted datetime:', encounterDateTime);

                const method = isUpdate ? 'PUT' : 'POST';
                const url = '/bsemr/interface/forms/patientEncounterAPI/new.php';
                
                if (isUpdate) {
                    apiData.id = currentEncounterId;
                }

                const response = await fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    credentials: 'include',
                    body: JSON.stringify(apiData)
                });

                const data = await response.json();
                
                if (response.ok && data.success) {
                    alert(isUpdate ? 'Encounter updated successfully!' : 'Encounter created successfully!');
                    // Handle both response formats: data.id or data.data.id
                    currentEncounterId = data.id || (data.data && data.data.id) || null;
                    updateEncounterButtonsState();
                    closeEncounterModal();
                } else {
                    alert('Error: ' + (data.error || 'Unknown error occurred'));
                }
            } catch (error) {
                console.error('Error saving encounter:', error);
                alert('Error saving encounter: ' + error.message);
            }
        });

        modal.appendChild(content);
        document.body.appendChild(modal);
        // Bind text templates for dynamically added fields
        if (window.bindTextTemplatesNow) window.bindTextTemplatesNow();
    }

    function closeEncounterModal() {
        const modal = document.getElementById('encounterModal');
        if (modal) modal.remove();
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Disable "Arrived" option if user doesn't have encounter permissions
        if (!hasEncounterPermission) {
            const apptStatusDropdown = document.querySelector('select[name="form_apptstatus"]');
            if (apptStatusDropdown) {
                const arrivedOption = apptStatusDropdown.querySelector('option[value="Arrived"]');
                if (arrivedOption) {
                    arrivedOption.disabled = true;
                    arrivedOption.textContent += ' (No Permission)';
                }
            }
        }

        // Add the Add Encounter button after the status dropdown
        const apptStatusDropdown = document.querySelector('select[name="form_apptstatus"]');
        var showAddEncounterButton = <?php echo $showAddEncounterButton ? 'true' : 'false'; ?>;
        var showAddGroupEncounterButton = <?php echo $showAddGroupEncounterButton ? 'true' : 'false'; ?>;
        var isGroupEvent = <?php echo ($groupid && $groupid !== '0') ? 'true' : 'false'; ?>;
        if (apptStatusDropdown && showAddEncounterButton && !isGroupEvent) {
            let addEncounterBtn = document.createElement('button');
            addEncounterBtn.type = 'button';
            addEncounterBtn.id = 'addEncounterBtn';
            addEncounterBtn.className = 'btn btn-primary ml-2';
            addEncounterBtn.textContent = 'Add Encounter';
            addEncounterBtn.disabled = true;
            addEncounterBtn.style.marginLeft = '8px';
            addEncounterBtn.style.marginTop = '8px';
            addEncounterBtn.onclick = function() { showEncounterModal(); };
            apptStatusDropdown.parentNode.insertBefore(addEncounterBtn, apptStatusDropdown.nextSibling);
            // Update button state when status changes
            apptStatusDropdown.addEventListener('change', updateEncounterButtonsState);
        }
        if (apptStatusDropdown && showAddGroupEncounterButton && isGroupEvent) {
            let addGroupEncounterBtn = document.createElement('button');
            addGroupEncounterBtn.type = 'button';
            addGroupEncounterBtn.id = 'addGroupEncounterBtn';
            addGroupEncounterBtn.className = 'btn btn-primary ml-2';
            addGroupEncounterBtn.textContent = 'Add Group Encounter';
            addGroupEncounterBtn.disabled = true;
            addGroupEncounterBtn.style.marginLeft = '8px';
            addGroupEncounterBtn.style.marginTop = '8px';
            addGroupEncounterBtn.onclick = function() { showGroupEncounterModal(); };
            apptStatusDropdown.parentNode.insertBefore(addGroupEncounterBtn, apptStatusDropdown.nextSibling);
            // Update button state when status changes
            apptStatusDropdown.addEventListener('change', updateEncounterButtonsState);
        }
        // Initialize button states after buttons are created
        updateEncounterButtonsState();
        // Remove automatic modal opening on status change
        // Only close the modal if status is changed away from Arrived
        if (apptStatusDropdown) {
            apptStatusDropdown.addEventListener('change', function () {
                if (this.value !== 'Arrived') {
                    closeEncounterModal();
                }
            });
        }

        // Get the appointment status dropdown
        try {

            const syncFeeSheetButton = document.getElementById('syncFeeSheet');
            if(syncFeeSheetButton){
                syncFeeSheetButton.addEventListener('click', async function() {
                try {
                    const apiUrl = '/bsemr/interface/others/syncFeeSheet.php';
                    const response = await fetch(apiUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        credentials: 'include',
                        body: JSON.stringify({ 
                          eid: <?php echo isset($eid) ? $eid : "''"; ?> ,
                        })
                    });

                    let data;
                    let isJson = true;
                    try {
                        data = await response.clone().json();
                    } catch (jsonError) {
                        isJson = false;
                    }

                    if (isJson) {
                        // Check if the HTTP response status is not OK (non-200)
                        if (!response.ok) {
                            throw new Error(`Error: ${data.message}: ${data.details}}`);
                        }
                        // Extract meeting data
                        const { price_level } = data.data;
                        console.log("Response:", data);
                        if(data.success){
                            alert(data.message);
                            // Show the Process Billing button after successful sync
                            showProcessBillingButton();
                        }
                    } else {
                        // Not JSON, treat as HTML and show in a modal dialog
                        const html = await response.text();
                        showHtmlDialog(html);
                    }
                } catch (error) {
                    // Log error to console for debugging
                    console.error("Error in syncFeeSheet:", error);
                    // Show user-friendly error message
                    alert(`Error: ${error.message}`);
                }
                })
            }

            // Function to show Process Billing button
            function showProcessBillingButton() {
                const processBillingContainer = document.getElementById('processBillingContainer');
                if (!processBillingContainer) {
                    // Create the button container if it doesn't exist
                    const syncButtonRow = document.getElementById('syncFeeSheet')?.closest('.form-row');
                    if (syncButtonRow) {
                        const newRow = document.createElement('div');
                        newRow.className = 'form-row mx-2';
                        newRow.id = 'processBillingContainer';
                        newRow.innerHTML = `
                            <div class="col-sm form-group">
                                <input class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-primary" type='button' id='processBilling'
                                    value='<?php echo xla('Process Billing'); ?>' />
                            </div>
                        `;
                        syncButtonRow.parentNode.insertBefore(newRow, syncButtonRow.nextSibling);
                        // Attach event handler to the newly created button
                        attachProcessBillingHandler();
                    }
                } else {
                    // Show the existing button container
                    processBillingContainer.style.display = '';
                    const processBillingButton = document.getElementById('processBilling');
                    if (processBillingButton) {
                        processBillingButton.style.display = '';
                    }
                }
            }

            // Function to process billing for a single patient
            async function processBillingForPatient(pid, encounter, modal) {
                // Find the button for this patient
                const buttonId = `processBillingPatient_${pid}_${encounter}`;
                const patientButton = document.getElementById(buttonId);
                if (!patientButton) return;

                // Disable button during processing
                const originalText = patientButton.textContent;
                patientButton.disabled = true;
                patientButton.textContent = 'Processing...';

                try {
                    // Check if claim was already sent
                    let forceResend = false;
                    try {
                        const checkUrl = '/bsemr/interface/billing/billing_process_api.php';
                        const checkResponse = await fetch(checkUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            credentials: 'include',
                            body: JSON.stringify({ 
                                eid: eid,
                                pid: pid,
                                encounter: encounter,
                                mode: 'x12',
                                action: 'validate'
                            })
                        });
                        
                        const checkData = await checkResponse.json();
                        
                        if (checkData.data && checkData.data.already_sent) {
                            const confirmResend = confirm('This claim has already been sent. Do you want to send it again?');
                            if (!confirmResend) {
                                patientButton.disabled = false;
                                patientButton.textContent = originalText;
                                return;
                            }
                            forceResend = true;
                        }
                    } catch (checkError) {
                        console.error("Error checking claim status:", checkError);
                        // Continue anyway if check fails
                    }

                    // Process billing for this patient
                    const apiUrl = '/bsemr/interface/billing/billing_process_api.php';
                    const response = await fetch(apiUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        credentials: 'include',
                        body: JSON.stringify({ 
                            eid: eid,
                            pid: pid,
                            encounter: encounter,
                            mode: 'x12',
                            action: 'continue',
                            force_resend: forceResend
                        })
                    });

                    const data = await response.json();

                    if (response.ok && data.success) {
                        alert(`Billing processed successfully for patient ${pid}!`);
                        // Refresh the modal to show updated status
                        if (modal && modal.parentNode) {
                            // Remove existing modal and show updated one
                            modal.remove();
                        }
                        await showBillingStatusModal();
                    } else {
                        // Handle errors
                        let errorMsg = 'Error processing billing: ';
                        if (data.validation_errors && data.validation_errors.length > 0) {
                            errorMsg += '\n\nValidation errors:\n';
                            data.validation_errors.forEach(err => {
                                errorMsg += '• ' + err + '\n';
                            });
                        } else {
                            errorMsg += (data.error || data.message || 'Unknown error occurred');
                        }
                        alert(errorMsg);
                        // Refresh the modal to show updated status (even if there were errors)
                        if (modal && modal.parentNode) {
                            // Remove existing modal and show updated one
                            modal.remove();
                        }
                        await showBillingStatusModal();
                    }
                } catch (error) {
                    console.error("Error processing billing for patient:", error);
                    alert('Error processing billing: ' + error.message);
                } finally {
                    // Re-enable button if it still exists (modal might have been refreshed)
                    const button = document.getElementById(buttonId);
                    if (button) {
                        button.disabled = false;
                        button.textContent = originalText;
                    }
                }
            }

            // Function to show billing status modal
            async function showBillingStatusModal() {
                if (!eid || eid === 0) {
                    alert('Event ID is required to view billing status.');
                    return;
                }

                // Remove any existing modal
                const existingModal = document.getElementById('billingStatusModal');
                if (existingModal) existingModal.remove();

                // Create modal
                const modal = document.createElement('div');
                modal.id = 'billingStatusModal';
                modal.style.position = 'fixed';
                modal.style.top = '0';
                modal.style.left = '0';
                modal.style.width = '100vw';
                modal.style.height = '100vh';
                modal.style.background = 'rgba(0,0,0,0.5)';
                modal.style.display = 'flex';
                modal.style.alignItems = 'center';
                modal.style.justifyContent = 'center';
                modal.style.zIndex = '9999';

                const content = document.createElement('div');
                content.style.background = '#fff';
                content.style.padding = '24px';
                content.style.borderRadius = '8px';
                content.style.maxWidth = '90vw';
                content.style.maxHeight = '85vh';
                content.style.overflow = 'auto';
                content.style.width = '100%';
                content.style.minWidth = '600px';

                // Show loading state
                content.innerHTML = '<h3>Billing Status</h3><p>Loading billing status...</p>';

                modal.appendChild(content);
                document.body.appendChild(modal);

                try {
                    // Fetch billing status
                    const statusUrl = `/bsemr/interface/billing/get_billing_status_api.php?eid=${eid}`;
                    const statusResponse = await fetch(statusUrl, {
                        method: 'GET',
                        credentials: 'include'
                    });

                    if (!statusResponse.ok) {
                        throw new Error('Failed to fetch billing status');
                    }

                    const statusData = await statusResponse.json();

                    if (!statusData.success) {
                        throw new Error(statusData.error || 'Failed to load billing status');
                    }

                    const records = statusData.data || [];

                    // Build HTML for billing status
                    let html = '<div style="margin-bottom: 20px;">';
                    html += '<h3 style="margin-bottom: 15px;">Billing Status</h3>';

                    if (records.length === 0) {
                        html += '<p style="color: #666;">No billing status records found for this event.</p>';
                    } else {
                        // Group records by status for better display
                        const statusGroups = {
                            'success': [],
                            'validation_error': [],
                            'error': [],
                            'already_sent': [],
                            'pending': []
                        };

                        records.forEach(record => {
                            const status = record.billing_status || 'pending';
                            if (statusGroups[status]) {
                                statusGroups[status].push(record);
                            } else {
                                statusGroups['pending'].push(record);
                            }
                        });

                        // Status badge helper
                        function getStatusBadge(status) {
                            const badges = {
                                'success': '<span style="background: #28a745; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;">Success</span>',
                                'validation_error': '<span style="background: #ffc107; color: #000; padding: 4px 8px; border-radius: 4px; font-size: 12px;">Validation Error</span>',
                                'error': '<span style="background: #dc3545; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;">Error</span>',
                                'already_sent': '<span style="background: #17a2b8; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;">Already Sent</span>',
                                'pending': '<span style="background: #6c757d; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;">Pending</span>'
                            };
                            return badges[status] || badges['pending'];
                        }

                        // Display each patient's billing status
                        html += '<div style="margin-top: 15px;">';
                        records.forEach((record, index) => {
                            const patientName = record.patient_name || `Patient ${record.pid}`;
                            // Display insurance name next to patient name
                            const insuranceDisplay = record.insurance_name ? ` <span style="color: #666; font-size: 0.9em; font-weight: normal;">(${record.insurance_name})</span>` : '';
                            html += `<div style="border: 1px solid #ddd; border-radius: 4px; padding: 15px; margin-bottom: 15px; background: #f9f9f9;">`;
                            html += `<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">`;
                            html += `<h4 style="margin: 0;">${patientName}${insuranceDisplay}</h4>`;
                            html += `<div style="display: flex; align-items: center; gap: 10px;">`;
                            html += getStatusBadge(record.billing_status);
                            html += `<button type="button" class="btn btn-sm btn-primary" id="processBillingPatient_${record.pid}_${record.encounter}" style="font-size: 12px; padding: 4px 12px;">Process Billing</button>`;
                            html += `</div>`;
                            html += `</div>`;

                            // Show validation errors if any
                            if (record.validation_errors && Array.isArray(record.validation_errors) && record.validation_errors.length > 0) {
                                html += `<div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 10px; margin: 10px 0; border-radius: 4px;">`;
                                html += `<strong style="color: #856404;">Validation Errors:</strong><ul style="margin: 5px 0; padding-left: 20px;">`;
                                record.validation_errors.forEach(err => {
                                    const errorText = typeof err === 'string' ? err : (err.error || JSON.stringify(err));
                                    html += `<li style="color: #856404; margin: 5px 0;">${errorText}</li>`;
                                });
                                html += `</ul></div>`;
                            }

                            // Show error message if any
                            if (record.error_message) {
                                html += `<div style="background: #f8d7da; border-left: 4px solid #dc3545; padding: 10px; margin: 10px 0; border-radius: 4px;">`;
                                html += `<strong style="color: #721c24;">Error:</strong> <span style="color: #721c24;">${record.error_message}</span>`;
                                html += `</div>`;
                            }

                            // Show bill info if any
                            if (record.bill_info) {
                                html += `<div style="background: #d1ecf1; border-left: 4px solid #17a2b8; padding: 10px; margin: 10px 0; border-radius: 4px;">`;
                                html += `<strong style="color: #0c5460;">Billing Info:</strong>`;
                                html += `<div style="color: #0c5460; margin-top: 5px; white-space: pre-wrap; font-family: monospace; font-size: 12px;">${record.bill_info}</div>`;
                                html += `</div>`;
                            }

                            // Show additional info
                            html += `<div style="font-size: 12px; color: #666; margin-top: 10px;">`;
                            html += `<div>Patient ID: ${record.pid} | Encounter: ${record.encounter}</div>`;
                            if (record.processed_at) {
                                html += `<div>Processed: ${new Date(record.processed_at).toLocaleString()}</div>`;
                            }
                            if (record.already_sent) {
                                html += `<div style="color: #17a2b8; font-weight: bold;">✓ Claim already sent</div>`;
                            }
                            html += `</div>`;

                            html += `</div>`;
                        });
                        html += '</div>';
                    }

                    html += '<div style="margin-top: 20px; text-align: right; border-top: 1px solid #ddd; padding-top: 15px;">';
                    html += '<button type="button" class="btn btn-primary" id="processBillingFromModal" style="margin-right: 10px;">Process Billing</button>';
                    html += '<button type="button" class="btn btn-secondary" id="closeBillingStatusModal">Close</button>';
                    html += '</div>';

                    content.innerHTML = html;

                    // Attach event handlers
                    document.getElementById('closeBillingStatusModal').onclick = function() {
                        modal.remove();
                    };

                    document.getElementById('processBillingFromModal').onclick = async function() {
                        modal.remove();
                        // Call the original process billing function
                        await processBillingFromButton();
                    };

                    // Attach event handlers for individual patient process billing buttons
                    records.forEach((record) => {
                        const buttonId = `processBillingPatient_${record.pid}_${record.encounter}`;
                        const patientButton = document.getElementById(buttonId);
                        if (patientButton) {
                            patientButton.onclick = async function() {
                                await processBillingForPatient(record.pid, record.encounter, modal);
                            };
                        }
                    });

                } catch (error) {
                    console.error('Error loading billing status:', error);
                    content.innerHTML = `
                        <h3>Billing Status</h3>
                        <div style="color: #dc3545; padding: 15px; background: #f8d7da; border-radius: 4px; margin: 15px 0;">
                            <strong>Error:</strong> ${error.message}
                        </div>
                        <div style="text-align: right; margin-top: 20px;">
                            <button type="button" class="btn btn-secondary" onclick="this.closest('#billingStatusModal').remove()">Close</button>
                        </div>
                    `;
                }
            }

            // Function to process billing (extracted from original handler)
            async function processBillingFromButton() {
                const processBillingButton = document.getElementById('processBilling');
                if (!processBillingButton) return;

                // Declare forceResend in outer scope so it's accessible later
                let forceResend = false;
                
                // First, check if claim was already sent
                try {
                    const checkUrl = '/bsemr/interface/billing/billing_process_api.php';
                    const checkResponse = await fetch(checkUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        credentials: 'include',
                        body: JSON.stringify({ 
                            eid: eid,
                            mode: 'x12',
                            action: 'validate' // Use validate to check without processing
                        })
                    });
                    
                    const checkData = await checkResponse.json();
                    
                    // Check if claim was already sent (handle both individual and group events)
                    if (checkData.data) {
                        // Group event: check patients array
                        if (checkData.data.is_group_event && checkData.data.patients) {
                            const patientsWithAlreadySent = checkData.data.patients.filter(p => p.already_sent);
                            if (patientsWithAlreadySent.length > 0) {
                                const patientNames = patientsWithAlreadySent.map(p => p.patient_name || `Patient ${p.pid}`).join(', ');
                                const confirmResend = confirm(`The following patient(s) have already sent claims: ${patientNames}\n\nDo you want to send them again?`);
                                if (!confirmResend) {
                                    return; // User cancelled
                                }
                                forceResend = true; // User confirmed, set flag to allow resending
                            }
                        } 
                        // Individual event: check direct already_sent flag
                        else if (checkData.data.already_sent) {
                            const confirmResend = confirm('This claim has already been sent. Do you want to send it again?');
                            if (!confirmResend) {
                                return; // User cancelled
                            }
                            forceResend = true; // User confirmed, set flag to allow resending
                        }
                    }
                } catch (checkError) {
                    console.error("Error checking claim status:", checkError);
                    // Continue anyway if check fails
                }
                
                // Disable button during processing
                processBillingButton.disabled = true;
                processBillingButton.value = 'Processing...';
                
                try {
                    const apiUrl = '/bsemr/interface/billing/billing_process_api.php';
                    const response = await fetch(apiUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        credentials: 'include',
                        body: JSON.stringify({ 
                            eid: <?php echo isset($eid) ? $eid : 'null'; ?>,
                            mode: 'x12',
                            action: 'continue',
                            force_resend: forceResend
                        })
                    });

                    const data = await response.json();
                    
                    // Check if the error is about already sent claim requiring confirmation
                    // Handle both individual and group events
                    let requiresConfirmation = false;
                    let confirmationMessage = '';
                    
                    // Check for group event structure
                    if (data.data && data.data.is_group_event && data.data.patients) {
                        const patientsRequiringConfirmation = data.data.patients.filter(p => p.already_sent && p.requires_confirmation);
                        if (patientsRequiringConfirmation.length > 0) {
                            requiresConfirmation = true;
                            const patientNames = patientsRequiringConfirmation.map(p => p.patient_name || `Patient ${p.pid}`).join(', ');
                            confirmationMessage = `The following patient(s) have already sent claims: ${patientNames}\n\nDo you want to send them again?`;
                        }
                    }
                    // Check for individual event structure
                    else if (!response.ok && data.error && data.error.includes('already been sent') && data.requires_confirmation) {
                        requiresConfirmation = true;
                        confirmationMessage = 'This claim has already been sent. Do you want to send it again?';
                    }
                    
                    if (requiresConfirmation) {
                        // Show confirmation dialog
                        const confirmResend = confirm(confirmationMessage);
                        if (confirmResend) {
                            // Retry with force_resend flag
                            const retryResponse = await fetch(apiUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json'
                                },
                                credentials: 'include',
                                body: JSON.stringify({ 
                                    eid: <?php echo isset($eid) ? $eid : 'null'; ?>,
                                    mode: 'x12',
                                    action: 'continue',
                                    force_resend: true
                                })
                            });
                            
                            const retryData = await retryResponse.json();
                            
                            if (retryResponse.ok && retryData.success) {
                                // Show success and refresh billing status
                                alert('Billing processed successfully!');
                                showBillingStatusModal();
                            } else {
                                // Show errors
                                handleBillingErrors(retryData, retryResponse);
                            }
                        }
                        // If user cancelled, just return (don't show error)
                        return;
                    }
                    
                    if (response.ok && data.success) {
                        // Show success and refresh billing status
                        alert('Billing processed successfully!');
                        showBillingStatusModal();
                    } else {
                        // Show errors
                        handleBillingErrors(data, response);
                    }
                } catch (error) {
                    console.error("Error in processBilling:", error);
                    alert('Error processing billing: ' + error.message);
                } finally {
                    // Re-enable button
                    processBillingButton.disabled = false;
                    processBillingButton.value = '<?php echo xla('Process Billing'); ?>';
                }
            }

            // Helper function to handle billing errors
            function handleBillingErrors(data, response) {
                // Handle errors for both individual and group events
                // Check for group event structure
                if (data.data && data.data.is_group_event && data.data.patients) {
                    // First check for aggregated validation_errors array (new structure)
                    let patientsWithValidationErrors = [];
                    if (data.data.validation_errors && Array.isArray(data.data.validation_errors) && data.data.validation_errors.length > 0) {
                        // Use the aggregated validation_errors array
                        patientsWithValidationErrors = data.data.validation_errors;
                    } else {
                        // Fallback: check individual patient validation_errors
                        patientsWithValidationErrors = data.data.patients.filter(p => p.validation_errors && p.validation_errors.length > 0);
                    }
                    
                    if (patientsWithValidationErrors.length > 0) {
                        // Show validation errors
                        let errorMsg = 'Validation errors found. The batch file was NOT sent:\n\n';
                        patientsWithValidationErrors.forEach(function(patient) {
                            const patientName = patient.patient_name || `Patient ${patient.pid || 'Unknown'}`;
                            errorMsg += `${patientName}:\n`;
                            // Handle both array format (new) and direct errors (old)
                            const errors = Array.isArray(patient.errors) ? patient.errors : (patient.validation_errors || []);
                            errors.forEach(function(err) {
                                errorMsg += '  • ' + err + '\n';
                            });
                        });
                        errorMsg += '\nPlease resolve these errors and try again.';
                        alert(errorMsg);
                    } else if (data.data.errors && data.data.errors.length > 0) {
                        // Show general errors from group event
                        alert('Error processing billing: ' + data.data.errors.join('\n'));
                    } else if (data.message) {
                        // Show message from response
                        alert('Error processing billing: ' + data.message);
                    } else {
                        alert('Error processing billing: ' + (data.error || 'Unknown error occurred'));
                    }
                } 
                // Individual event validation errors
                else if (data.validation_errors && data.validation_errors.length > 0) {
                    let errorMsg = 'Validation errors found. The batch file was NOT sent:\n\n';
                    data.validation_errors.forEach(function(err) {
                        errorMsg += '• ' + err + '\n';
                    });
                    errorMsg += '\nPlease resolve these errors and try again.';
                    alert(errorMsg);
                } 
                // Individual event general errors
                else {
                    alert('Error processing billing: ' + (data.error || data.message || 'Unknown error occurred'));
                }
            }

            // Function to attach Process Billing button handler
            function attachProcessBillingHandler() {
                const processBillingButton = document.getElementById('processBilling');
                if (processBillingButton && !processBillingButton.hasAttribute('data-handler-attached')) {
                    processBillingButton.setAttribute('data-handler-attached', 'true');
                    processBillingButton.addEventListener('click', async function() {
                        // Show billing status modal first
                        await showBillingStatusModal();
                    });
                }
            }

            // Process Billing button handler - attach if button exists on page load
            const processBillingButton = document.getElementById('processBilling');
            if(processBillingButton){
                attachProcessBillingHandler();
            }

            // Helper to show HTML in a modal dialog
            function showHtmlDialog(html) {
                // Remove any existing modal
                const existingModal = document.getElementById('customHtmlModal');
                if (existingModal) existingModal.remove();
                // Create modal elements
                const modal = document.createElement('div');
                modal.id = 'customHtmlModal';
                modal.style.position = 'fixed';
                modal.style.top = '0';
                modal.style.left = '0';
                modal.style.width = '100vw';
                modal.style.height = '100vh';
                modal.style.background = 'rgba(0,0,0,0.5)';
                modal.style.display = 'flex';
                modal.style.alignItems = 'center';
                modal.style.justifyContent = 'center';
                modal.style.zIndex = '9999';

                const content = document.createElement('div');
                content.style.background = '#fff';
                content.style.padding = '24px';
                content.style.borderRadius = '8px';
                content.style.maxWidth = '90vw';
                content.style.maxHeight = '80vh';
                content.style.overflow = 'auto';
                content.innerHTML = html;

                const closeBtn = document.createElement('button');
                closeBtn.textContent = 'Close';
                closeBtn.style.marginBottom = '12px';
                closeBtn.className = 'btn btn-secondary';
                closeBtn.onclick = function() {
                    modal.remove();
                };
                content.prepend(closeBtn);

                modal.appendChild(content);
                document.body.appendChild(modal);
            }

            const editEncounterButton = document.getElementById('editEncounter');
            if (editEncounterButton) {
                editEncounterButton.addEventListener('click', function () {
                console.log("Clicked");
                    // Check if "Arrived" is selected
                    try {
                        // Create iframe if it doesn't exist
                        let iframe = document.getElementById('encounterPopup');
                        iframe = document.createElement('iframe');
                        iframe.id = 'encounterPopup';
                        <?php
                        if (isset($formId)) {
                            echo ("iframe.src = '/bsemr/interface/patient_file/encounter/view_form.php?id=" . $formId . "&formname=newpatient&iframeMode=true';");
                        }
                        ?>

                        iframe.style.display = 'block';
                        iframe.style.width = '100%';
                        iframe.style.height = '800px';
                        iframe.style.border = '1px solid #ccc';
                        iframe.style.marginTop = '15px';

                        // Add iframe after the form group div
                        this.closest('.col-sm.form-group').insertAdjacentElement('afterend', iframe);

                    } catch (error) {
                        console.error('Error checking appointment status dropdown:', error);
                    }
                });

            }

            const attendanceButton = document.getElementById('attendance');
            if (attendanceButton) {
                attendanceButton.addEventListener('click', function () {
                    showGroupAttendanceModal();
                });
            }
            const apptStatusDropdown = document.querySelector('select[name="form_apptstatus"]');

            if (apptStatusDropdown) {
                // Add change event listener
                apptStatusDropdown.addEventListener('change', function () {
                    if (blockAppointmentChangeEvent) {
                        blockAppointmentChangeEvent = false;
                        return;
                    }
                    // Prevent selecting "Arrived" (patient) or "Took Place" (group) without an encounter
                    try {
                        const selectedStatus = this.value;
                        console.log("Here is groupid: ", groupid);
                        const isGroupEvent = groupid && groupid !== 0;
                        const requiresEncounter = (!isGroupEvent && selectedStatus === arrivedStatusValue) || 
                                                  (isGroupEvent && selectedStatus === tookPlaceStatusValue);
                        
                        if (requiresEncounter && (currentEncounterId === null || currentEncounterId === undefined)) {
                            // Revert to previous value
                            const previousValue = this.getAttribute('data-previous-value') || '';
                            this.value = previousValue;
                            
                            // Update button states after revert
                            updateEncounterButtonsState();
                            
                            // Show alert (Temporary disabled)
                            //if (!isGroupEvent) {
                            //    alert('<?php echo xls("You must create an encounter before setting the status to Arrived. Please use the Add Encounter button first."); ?>');
                            //} else {
                            //    alert('<?php echo xls("You must create a group encounter before setting the status to Took Place. Please use the Add Group Encounter button first."); ?>');
                            //}
                            //return;
                        }
                        
                        // Store current value for next change
                        this.setAttribute('data-previous-value', selectedStatus);
                        
                        // Update button states based on current status and encounter
                        updateEncounterButtonsState();
                        
                        // Only close the modal if status is changed away from Arrived/Took Place
                        if (this.value !== arrivedStatusValue && this.value !== tookPlaceStatusValue) {
                            closeEncounterModal();
                        }
                        // (No modal open on Arrived/Took Place, only via Add Encounter button)
                    } catch (error) {
                        console.error('Error checking appointment status dropdown:', error);
                    }
                });
                
                // Store initial value
                if (apptStatusDropdown.value) {
                    apptStatusDropdown.setAttribute('data-previous-value', apptStatusDropdown.value);
                }

                // Remove the trigger that opens the modal if "Arrived" is already selected on page load
                // (No need to dispatch change event here)
            }
        } catch (error) {
            console.error('Error adding change event listener for appointment status dropdown:', error);
        }
    });
    <?php require $GLOBALS['srcdir'] . "/formatting_DateToYYYYMMDD_js.js.php" ?>

    var mypcc = '<?php echo $GLOBALS['phone_country_code'] ?>';

    var durations = new Array();
    <?php
    // Read the event categories, generate their options list, and get
    // the default event duration from them if this is a new event.
    $cattype = 0;
    if (!empty($_GET['prov']) && ($_GET['prov'] == true)) {
        $cattype = 1;
    }

    if ($_GET['group'] == true) {
        $cattype = 3;
    }

    $cres = sqlStatement("SELECT pc_catid, pc_cattype, pc_catname, " .
        "pc_recurrtype, pc_duration, pc_end_all_day " .
        "FROM openemr_postcalendar_categories where pc_active = 1 ORDER BY pc_seq");
    $catoptions = "";
    $prefcat_options = "    <option value='0'>-- " . xlt("None{{Category}}") . " --</option>\n";
    $thisduration = 0;
    if ($eid) {
        $thisduration = $row['pc_alldayevent'] ? 1440 : round($row['pc_duration'] / 60);
    }

    while ($crow = sqlFetchArray($cres)) {
        $duration = round($crow['pc_duration'] / 60);
        if ($crow['pc_end_all_day']) {
            $duration = 1440;
        }

        // This section is to build the list of preferred categories:
        if ($duration) {
            $prefcat_options .= "    <option value='" . attr($crow['pc_catid']) . "'";
            if ($eid) {
                if ($crow['pc_catid'] == $row['pc_prefcatid']) {
                    $prefcat_options .= " selected";
                }
            }

            $prefcat_options .= ">" . text(xl_appt_category($crow['pc_catname'])) . "</option>\n";
        }

        if ($crow['pc_cattype'] != $cattype) {
            continue;
        }

        echo " durations[" . attr($crow['pc_catid']) . "] = " . attr($duration) . "\n";
        // echo " rectypes[" . $crow['pc_catid'] . "] = " . $crow['pc_recurrtype'] . "\n";
        $catoptions .= "    <option value='" . attr($crow['pc_catid']) . "'";
        if ($eid) {
            if ($crow['pc_catid'] == $row['pc_catid']) {
                $catoptions .= " selected";
            }
        } else {
            if ($crow['pc_catid'] == $default_catid) {
                $catoptions .= " selected";
                $thisduration = $duration;
            }
        }

        $catoptions .= ">" . text(xl_appt_category($crow['pc_catname'])) . "</option>\n";
    }
    ?>

    <?php require($GLOBALS['srcdir'] . "/restoreSession.php"); ?>

    // This is for callback by the find-patient popup.
    function setpatient(pid, lname, fname, dob) {
        var f = document.forms[0];
        f.form_patient.value = lname + ', ' + fname;
        f.form_pid.value = pid;
        dobstyle = (dob == '' || dob.substr(5, 10) == '00-00') ? '' : 'none';
        document.getElementById('dob_row').style.display = dobstyle;
    }

    // This invokes the find-patient popup.
    function sel_patient() {
        let title = '<?php echo xlt('Patient Search'); ?>';
        dlgopen('find_patient_popup.php', 'findPatient', 650, 300, '', title);
    }

    // This invokes javascript listener.
    <?php
    $eventDispatcher->dispatch(AppointmentRenderEvent::RENDER_JAVASCRIPT, new AppointmentRenderEvent($row), 10);
    ?>

    // This is for callback by the find-group popup.
    function setgroup(gid, name, end_date) {
        var f = document.forms[0];
        f.form_group.value = name;
        f.form_gid.value = gid;
        if (f.form_enddate.value == "") {
            f.form_enddate.value = end_date;
        }

    }

    // This invokes the find-group popup.
    function sel_group() {
        top.restoreSession();
        let title = '<?php echo xlt('Group Search'); ?>';
        dlgopen('find_group_popup.php', '_blank', 650, 300, '', title);
    }

    // Do whatever is needed when a new event category is selected.
    // For now this means changing the event title and duration.
    function set_display() {
        var f = document.forms[0];
        var s = f.form_category;
        if (s.selectedIndex >= 0) {
            var catid = s.options[s.selectedIndex].value;
            var style_apptstatus = document.getElementById('title_apptstatus').style;
            var style_prefcat = document.getElementById('title_prefcat').style;
            if (catid == '2') { // In Office
                style_apptstatus.display = 'none';
                style_prefcat.display = '';
                f.form_apptstatus.style.display = 'none';
                f.form_prefcat.style.display = '';
            } else {
                style_prefcat.display = 'none';
                style_apptstatus.display = '';
                f.form_prefcat.style.display = 'none';
                f.form_apptstatus.style.display = '';
            }
        }
    }

    // Do whatever is needed when a new event category is selected.
    // For now this means changing the event title and duration.
    function set_category() {
        var f = document.forms[0];
        var s = f.form_category;
        if (s.selectedIndex >= 0) {
            var catid = s.options[s.selectedIndex].value;
            f.form_title.value = s.options[s.selectedIndex].text;
            var duration = parseInt(f.form_title.value.replace(/[^0-9.]/g, ""));
            f.form_duration.value = (duration) ? duration : durations[catid];
            f.form_duration.value = durations[catid];
            set_display();
        }
    }

    // Modify some visual attributes when the all-day or timed-event
    // radio buttons are clicked.
    function set_allday() {
        var f = document.forms[0];
        var color1 = 'var(--gray)';
        var color2 = 'var(--gray)';
        var disabled2 = true;
        if (document.getElementById('rballday1').checked) {
            color1 = '';
        }
        if (document.getElementById('rballday2').checked) {
            color2 = '';
            disabled2 = false;
        }
        document.getElementById('tdallday1').style.color = color1;
        document.getElementById('tdallday2').style.color = color2;
        //document.getElementById('tdallday3').style.color = color2;
        document.getElementById('tdallday4').style.color = color2;
        document.getElementById('tdallday5').style.color = color2;
        f.form_hour.disabled = disabled2;
        f.form_minute.disabled = disabled2;
        <?php if ($GLOBALS['time_display_format'] == 1) { ?>
            f.form_ampm.disabled = disabled2;
        <?php } ?>
        f.form_duration.disabled = disabled2;
    }

    // Modify some visual attributes when the Repeat checkbox is clicked.
    function set_repeat() {
        var f = document.forms[0];
        var isdisabled = true;
        var mycolor = 'var(--gray)';
        var myvisibility = 'hidden';
        if (f.form_repeat.checked) {
            f.days_every_week.checked = false;
            document.getElementById("days_label").style.color = mycolor;
            var days = document.getElementById("days").getElementsByTagName('input');
            var labels = document.getElementById("days").getElementsByTagName('label');
            for (var i = 0; i < days.length; i++) {
                days[i].disabled = isdisabled;
                labels[i].style.color = mycolor;
            }
            isdisabled = false;
            mycolor = 'var(--black)';
            myvisibility = 'visible';
        }
        f.form_repeat_type.disabled = isdisabled;
        f.form_repeat_freq.disabled = isdisabled;
        f.form_enddate.disabled = isdisabled;
        document.getElementById('tdrepeat1').style.color = mycolor;
        document.getElementById('tdrepeat2').style.color = mycolor;
    }

    // Event when days_every_week is checked.
    function set_days_every_week() {
        var f = document.forms[0];
        if (f.days_every_week.checked) {
            //disable regular repeat
            f.form_repeat.checked = false;
            f.form_repeat_type.disabled = true;
            f.form_repeat_freq.disabled = true;
            document.getElementById('tdrepeat1').style.color = 'var(--gray)';

            //enable end_date setting
            document.getElementById('tdrepeat2').style.color = 'var(--black)';
            f.form_enddate.disabled = false;

            var isdisabled = false;
            var mycolor = 'var(--black)';
            var myvisibility = 'visible';
        } else {
            var isdisabled = true;
            var mycolor = 'var(--gray)';
            var myvisibility = 'hidden';
        }
        document.getElementById("days_label").style.color = mycolor;
        var days = document.getElementById("days").getElementsByTagName('input');
        var labels = document.getElementById("days").getElementsByTagName('label');
        for (var i = 0; i < days.length; i++) {
            days[i].disabled = isdisabled;
            labels[i].style.color = mycolor;
        }

        //If no repetition is checked, disable end_date setting.
        if (!f.days_every_week.checked && !f.form_repeat.checked) {
            //disable end_date setting
            document.getElementById('tdrepeat2').style.color = mycolor;
            f.form_enddate.disabled = isdisabled;
        }
    }

    // Constants used by dateChanged() function.
    const occurNames = Array(
        '<?php echo xls("1st{{nth}}"); ?>',
        '<?php echo xls("2nd{{nth}}"); ?>',
        '<?php echo xls("3rd{{nth}}"); ?>',
        '<?php echo xls("4th{{nth}}"); ?>'
    );

    const weekDays = Array(
        '<?php echo xls("Sunday"); ?>',
        '<?php echo xls("Monday"); ?>',
        '<?php echo xls("Tuesday"); ?>',
        '<?php echo xls("Wednesday"); ?>',
        '<?php echo xls("Thursday"); ?>',
        '<?php echo xls("Friday"); ?>',
        '<?php echo xls("Saturday"); ?>'
    );

    // Monitor start date changes to adjust repeat type options.
    function dateChanged() {
        var f = document.forms[0];
        if (!f.form_date.value) return;
        var d = new Date(DateToYYYYMMDD_js(f.form_date.value));
        var downame = weekDays[d.getUTCDay()];
        var nthtext = '';
        var occur = Math.floor((d.getUTCDate() - 1) / 7);
        if (occur < 4) { // 5th is not allowed
            nthtext = occurNames[occur] + ' ' + downame;
        }
        var lasttext = '';
        var tmp = new Date(d.getUTCFullYear(), d.getUTCMonth() + 1, 0);
        if (tmp.getDate() - d.getUTCDate() < 7) { // Modified by epsdky 2016 (details in commit)
            // This is a last occurrence of the specified weekday on the month,
            // so permit that as an option.
            lasttext = '<?php echo xls("Last"); ?> ' + downame;
        }
        var si = f.form_repeat_type.selectedIndex;
        var opts = f.form_repeat_type.options;
        opts.length = 5; // remove any nth and Last entries
        if (nthtext) {
            opts[opts.length] = new Option(nthtext, '5');
        }
        if (lasttext) {
            opts[opts.length] = new Option(lasttext, '6');
        }
        if (si < opts.length) {
            f.form_repeat_type.selectedIndex = si;
        } else {
            f.form_repeat_type.selectedIndex = 5;
        } // Added by epsdky 2016 (details in commit)
    }

    // This is for callback by the find-available popup.
    function setappt(year, mon, mday, hours, minutes) {
        //Infeg Save button should become active once an appointment is selected.
        $('#form_save').attr('disabled', false);
        var f = document.forms[0];
        <?php
        $currentDateFormat = $GLOBALS['date_display_format'];
        if ($currentDateFormat == 0) { ?>
            f.form_date.value = '' + year + '-' +
                ('' + (mon + 100)).substring(1) + '-' +
                ('' + (mday + 100)).substring(1);
        <?php } elseif ($currentDateFormat == 1) { ?>
            f.form_date.value = ('' + (mon + 100)).substring(1) + '/' +
                ('' + (mday + 100)).substring(1) + '/' +
                '' + year;
        <?php } elseif ($currentDateFormat == 2) { ?>
            f.form_date.value = ('' + (mday + 100)).substring(1) + '/' +
                ('' + (mon + 100)).substring(1) + '/' +
                '' + year;
        <?php } ?>
        f.form_hour.value = hours;
        <?php if ($GLOBALS['time_display_format'] == 1) { ?>
            f.form_hour.value = (hours > 12) ? hours - 12 : hours;
            f.form_ampm.selectedIndex = (hours >= 12) ? 1 : 0;
        <?php } ?>
        f.form_minute.value = ('' + (minutes + 100)).substring(1);
    }

    // Invoke the find-available popup.
    function find_available(extra) {
        //Infeg Save button should become active once an appointment is selected.
        $('#form_save').attr('disabled', false);
        top.restoreSession();
        // (CHEMED) Conditional value selection, because there is no <select> element
        // when making an appointment for a specific provider
        var s = document.forms[0].form_provider;
        var f = document.forms[0].facility;
        <?php if ($userid != 0) { ?>
            s = document.forms[0].form_provider.value;
            f = document.forms[0].facility.value;
        <?php } else { ?>
            s = document.forms[0].form_provider.options[s.selectedIndex].value;
            f = document.forms[0].facility.options[f.selectedIndex].value;
        <?php } ?>
        var c = document.forms[0].form_category;
        var formDate = document.forms[0].form_date;
        let title = <?php echo xlj('Available Appointments Calendar'); ?>;
        dlgopen('<?php echo $GLOBALS['web_root']; ?>/interface/main/calendar/find_appt_popup.php' +
            '?providerid=' + s +
            '&catid=' + c.options[c.selectedIndex].value +
            '&facility=' + f +
            '&startdate=' + formDate.value +
            '&evdur=' + document.forms[0].form_duration.value +
            '&eid=<?php echo (int) $eid; ?>' + extra,
            '', 725, 200, '', title);
    }

    // Add showGroupEncounterModal function
    function showGroupEncounterModal(isUpdate = false) {
        // Remove any existing modal
        const existingModal = document.getElementById('encounterModal');
        if (existingModal) existingModal.remove();

        // Get form data
        const category = document.getElementById('form_category').value;
        const provider = document.querySelector('select[name="form_provider"]').value;
        const eventDate = document.getElementById('form_date').value;
        const groupId = document.querySelector('input[name="form_gid"]').value;
        // Get time components
        const eventHour = document.querySelector('input[name="form_hour"]').value;
        const eventMinute = document.querySelector('input[name="form_minute"]').value;
        const ampm = document.querySelector('select[name="form_ampm"]')?.value;
        // Create datetime string - match the original PHP logic exactly
        let hour = parseInt(eventHour);
        let minute = parseInt(eventMinute);
        if (ampm && ampm == '2' && hour < 12) {
            hour += 12;
        }
        const formattedHour = hour.toString().padStart(2, '0');
        const formattedMinute = minute.toString().padStart(2, '0');
        const encounterDateTime = `${eventDate} ${formattedHour}:${formattedMinute}:00`;
        // Create modal
        const modal = document.createElement('div');
        modal.id = 'encounterModal';
        modal.style.position = 'fixed';
        modal.style.top = '0';
        modal.style.left = '0';
        modal.style.width = '100vw';
        modal.style.height = '100vh';
        modal.style.background = 'rgba(0,0,0,0.5)';
        modal.style.display = 'flex';
        modal.style.alignItems = 'center';
        modal.style.justifyContent = 'center';
        modal.style.zIndex = '9999';
        const content = document.createElement('div');
        content.style.background = '#fff';
        content.style.padding = '24px';
        content.style.borderRadius = '8px';
        content.style.maxWidth = '600px';
        content.style.maxHeight = '80vh';
        content.style.overflow = 'auto';
        content.style.width = '100%';
        const title = isUpdate ? 'Update Group Encounter' : 'Add Group Encounter';
        content.innerHTML = `
            <h3>${title}</h3>
            <form id="groupEncounterForm">
                <div class="form-group">
                    <label for="groupEncounterReason">Reason for Visit:</label>
                    <textarea name="reason" id="groupEncounterReason" class="form-control" cols="80" rows="4" required></textarea>
                </div>
                <div class="form-group mt-3">
                    <button type="submit" class="btn btn-primary">${isUpdate ? 'Update' : 'Save'} Group Encounter</button>
                    <button type="button" class="btn btn-secondary ml-2" onclick="closeEncounterModal()">Cancel</button>
                </div>
            </form>
        `;
        // Add event listener for form submission
        const form = content.querySelector('#groupEncounterForm');
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            const reason = document.getElementById('groupEncounterReason').value;
            try {
                const apiData = {
                    group_id: groupId,
                    date: encounterDateTime,
                    reason: reason,
                    pc_catid: category,
                    provider_id: provider,
                    create_patient_tracker: true,
                    eid: <?php echo isset($eid) ? $eid : 'null'; ?>
                };
                const method = isUpdate ? 'PUT' : 'POST';
                const url = '/bsemr/interface/forms/groupEncounterAPI/new.php';
                if (isUpdate) {
                    apiData.id = currentEncounterId;
                }
                const response = await fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    credentials: 'include',
                    body: JSON.stringify(apiData)
                });
                const data = await response.json();
                if (response.ok && data.success) {
                    alert(isUpdate ? 'Group encounter updated successfully!' : 'Group encounter created successfully!');
                    // Handle both response formats: data.id or data.data.id
                    currentEncounterId = data.id || (data.data && data.data.id) || null;
                    updateEncounterButtonsState();
                    closeEncounterModal();
                } else {
                    alert('Error: ' + (data.error || 'Unknown error occurred'));
                }
            } catch (error) {
                console.error('Error saving group encounter:', error);
                alert('Error saving group encounter: ' + error.message);
            }
        });
        modal.appendChild(content);
        document.body.appendChild(modal);
        // Bind text templates for dynamically added fields
        if (window.bindTextTemplatesNow) window.bindTextTemplatesNow();
    }

    // Group Attendance Modal logic
    function showGroupAttendanceModal() {
        // Remove any existing modal
        const existingModal = document.getElementById('groupAttendanceModal');
        if (existingModal) existingModal.remove();

        // Get group id and encounter id from PHP variables
        const groupId = <?php echo isset($groupid) ? json_encode($groupid) : 'null'; ?>;
        const encounterId = <?php echo isset($encounterId) ? json_encode($encounterId) : 'null'; ?>;
        const eventId = <?php echo isset($eid) ? json_encode($eid) : 'null'; ?>;
        if (!groupId || !encounterId) {
            alert('Group or Encounter ID missing.');
            return;
        }

        // Fetch group data
        fetch(`/bsemr/interface/forms/groupAttendanceAPI/get.php?group_id=${groupId}&encounter_id=${encounterId}&eid=${eventId}`)
            .then(response => response.json())
            .then(data => {
                if (!data.success) {
                    alert(data.error || 'Failed to fetch group attendance data.');
                    return;
                }
                renderGroupAttendanceModal(data, groupId, encounterId);
            })
            .catch(error => {
                console.error('Error fetching group data:', error);
                alert('Error fetching group data: ' + error.message);
            });
    }

    function renderGroupAttendanceModal(data, groupId, encounterId) {
        // Remove any existing modal
        const existingModal = document.getElementById('groupAttendanceModal');
        if (existingModal) existingModal.remove();

        const { participants, statuses, attendance, form_id, reason_for_visit, automated_attendance } = data;
        // Map attendance by pid for quick lookup
        const attendanceMap = {};
        (attendance || []).forEach(a => { attendanceMap[a.pid] = a; });

        // Modal container
        const modal = document.createElement('div');
        modal.id = 'groupAttendanceModal';
        modal.style.position = 'fixed';
        modal.style.top = '0';
        modal.style.left = '0';
        modal.style.width = '100vw';
        modal.style.height = '100vh';
        modal.style.background = 'rgba(0,0,0,0.5)';
        modal.style.display = 'flex';
        modal.style.alignItems = 'center';
        modal.style.justifyContent = 'center';
        modal.style.zIndex = '9999';

        // Modal content
        const content = document.createElement('div');
        content.style.background = '#fff';
        content.style.padding = '24px';
        content.style.borderRadius = '8px';
        content.style.maxWidth = '900px';
        content.style.maxHeight = '80vh';
        content.style.overflow = 'auto';
        content.style.width = '100%';

        // Bulk comment edit
        let bulkCommentValue = '';
        const bulkEditDiv = document.createElement('div');
        bulkEditDiv.style.marginBottom = '12px';
        bulkEditDiv.innerHTML = `
            <label><b>Bulk Comment:</b></label>
            <input type="text" id="bulkAttendanceComment" class="form-control" style="width: 60%; display: inline-block; margin-left: 8px;" />
            <button type="button" class="btn btn-sm btn-secondary ml-2" id="applyBulkComment">Apply to All</button>
        `;

        // Table
        let tableHtml = `<table class=\"table table-bordered table-sm\" style=\"margin-top: 12px;\">\n        <thead><tr><th>Name</th><th>Status</th><th>Comment</th></tr></thead><tbody>`;
        participants.forEach(p => {
            const att = attendanceMap[p.pid] || {};
            // If this is a new form and automated attendance exists, use it as default status
            let statusVal = '';
            if (form_id) {
                statusVal = att.meeting_patient_status || '';
            } else if (automated_attendance && automated_attendance[p.pid]) {
                if (automated_attendance[p.pid] === 'present') {
                    statusVal = '@';
                } else if (automated_attendance[p.pid] === 'excused') {
                    statusVal = '~';
                } else if (automated_attendance[p.pid] === 'absent') {
                    statusVal = '?';
                } else {
                    statusVal = '-';
                }
            }
            // If attendance is empty (new), use reason_for_visit as default comment
            const commentVal = (attendance && attendance.length > 0)
                ? (att.meeting_patient_comment || '')
                : (reason_for_visit || '');
            // Display insurance name next to patient name
            const insuranceDisplay = p.insurance_name ? ` <span style="color: #666; font-size: 0.9em;">(${p.insurance_name})</span>` : '';
            tableHtml += `<tr data-pid=\"${p.pid}\">\n            <td>${p.fname}, ${p.lname}${insuranceDisplay}</td>\n            <td><select class=\"form-control form-control-sm attendance-status\" data-pid=\"${p.pid}\">\n                ${statuses.map(s => `<option value=\"${s.option_id}\" ${s.option_id === statusVal ? 'selected' : ''}>${s.title}</option>`).join('')}\n            </select></td>\n            <td><input type=\"text\" class=\"form-control form-control-sm attendance-comment\" data-pid=\"${p.pid}\" value=\"${commentVal}\" /></td>\n        </tr>`;
        });
        tableHtml += '</tbody></table>';

        // Modal actions
        const actionsHtml = `
            <div style="margin-top: 18px; text-align: right;">
                <button type="button" class="btn btn-primary" id="saveGroupAttendance">Save</button>
                <button type="button" class="btn btn-secondary ml-2" id="cancelGroupAttendance">Cancel</button>
            </div>
        `;

        content.innerHTML = `<h3>Group Attendance</h3>`;
        content.appendChild(bulkEditDiv);
        content.innerHTML += tableHtml + actionsHtml;
        modal.appendChild(content);
        document.body.appendChild(modal);

        // Bulk comment logic
        document.getElementById('applyBulkComment').onclick = function() {
            const val = document.getElementById('bulkAttendanceComment').value;
            document.querySelectorAll('.attendance-comment').forEach(input => {
                input.value = val;
            });
        };

        // Cancel button
        document.getElementById('cancelGroupAttendance').onclick = function() {
            modal.remove();
        };

        // Save button
        document.getElementById('saveGroupAttendance').onclick = function() {
            // Gather attendance data
            const attendanceArr = [];
            participants.forEach(p => {
                const status = document.querySelector(`.attendance-status[data-pid='${p.pid}']`).value;
                const comment = document.querySelector(`.attendance-comment[data-pid='${p.pid}']`).value;
                attendanceArr.push({ pid: p.pid, status, comment });
            });
            // Build payload
            const payload = {
                group_id: groupId,
                encounter_id: encounterId,
                attendance: attendanceArr.reduce((acc, cur) => { acc[cur.pid] = { status: cur.status, comment: cur.comment }; return acc; }, {})
            };
            // If updating, add form_id
            let method = 'POST';
            let url = '/bsemr/interface/forms/groupAttendanceAPI/new.php';
            if (form_id) {
                payload.id = form_id;
                method = 'PUT';
            }
            fetch(url, {
                method: method,
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify(payload)
            })
            .then(response => response.json())
            .then(resp => {
                if (resp.success) {
                    alert('Group attendance saved successfully!');
                    modal.remove();
                } else {
                    alert('Error saving group attendance: ' + (resp.error || 'Unknown error'));
                }
            })
            .catch(error => {
                alert('Error saving group attendance: ' + error.message);
            });
        };
    }

</script>
<style>
    body {
        overflow-x: hidden;
    }
    @media (max-width: 768px) {
        body {
            margin-bottom: 15px;
        }
    }
</style>
</head>
<body class="add-edit-event">
<div class="container-fluid">
<nav class='mb-3'>
    <?php
        $provider_class = '';
        $group_class = '';
        $normal = '';
    if (!empty($_GET['prov']) && ($_GET['prov'] == true)) {
        $provider_class = " active ";
    } elseif ($_GET['group'] == true) {
        $group_class = " active";
    } else {
        $normal = " active";
    }
    ?>
    <ul class="nav nav-tabs nav-fill text-body">
        <?php
            $eid = $_REQUEST["eid"] ?? null;
            $startm = $_REQUEST["startampm"] ?? null;
            $starth = $_REQUEST["starttimeh"] ?? null;
            $uid = $_REQUEST["userid"] ?? null;
            $starttm = $_REQUEST["starttimem"] ?? null;
            $dt = $_REQUEST["date"] ?? null;
            $cid = $_REQUEST["catid"] ?? null;
        ?>
        <li class="nav-item">
            <a class="nav-link<?php echo $normal;?>" href='add_edit_event.php?startampm=<?php echo attr($startm);?>&starttimeh=<?php echo attr($starth);?>&userid=<?php echo attr($uid);?>&starttimem=<?php echo attr($starttm);?>&date=<?php echo attr($dt);?>&catid=<?php echo attr($cid);?>'><?php echo xlt('Patient');?></a>
        </li>
        <li class="nav-item" hidden>
            <a class="nav-link<?php echo $provider_class;?>" href='add_edit_event.php?prov=true&startampm=<?php echo attr($startm);?>&starttimeh=<?php echo attr($starth);?>&userid=<?php echo attr($uid);?>&starttimem=<?php echo attr($starttm);?>&date=<?php echo attr($dt);?>&catid=<?php echo attr($cid);?>'><?php echo xlt('Provider');?></a>
        </li>
        <?php if ($have_group_global_enabled) :?>
            <li class="nav-item">
                <a class="nav-link<?php echo $group_class ;?>" href='add_edit_event.php?group=true&startampm=<?php echo attr($startm);?>&starttimeh=<?php echo attr($starth);?>&userid=<?php echo attr($uid);?>&starttimem=<?php echo attr($starttm);?>&date=<?php echo attr($dt);?>&catid=<?php echo attr($cid);?>'><?php echo xlt('Group');?></a>
            </li>
        <?php endif ?>
    </ul>
</nav> <!-- nav-group -->
<form role="form" method='post' name='theform' id='theform' action='add_edit_event.php?eid=<?php echo attr($eid) ?>'>

<!-- ViSolve : Requirement - Redirect to Create New Patient Page -->
<input type='hidden' size='2' name='resname' value='empty' />
<?php
if (!empty($_POST["resname"]) && ($_POST["resname"] == "noresult")) {
    echo '
<script>
    // refresh and redirect the parent window
    if (!opener.closed && opener.refreshme) opener.refreshme();
    top.restoreSession();
    opener.document.location="../../new/new.php";
    // Close the window
    dlgclose();
</script>';
}
$classprov = 'current';
$classpati = '';
?>
<!-- ViSolve : Requirement - Redirect to Create New Patient Page -->
<input type="hidden" name="form_action" id="form_action" value="" />
<input type="hidden" name="recurr_affect" id="recurr_affect" value="" />
<!-- used for recurring events -->
<input type="hidden" name="selected_date" id="selected_date" value="<?php echo attr($date); ?>" />
<input type="hidden" name="event_start_date" id="event_start_date" value="<?php echo attr($eventstartdate); ?>" />
<!-- Following added by epsdky 2016 (details in commit) -->
<input type="hidden" name="old_repeats" id="old_repeats" value="<?php echo attr($repeats); ?>" />
<input type="hidden" name="rt2_flag2" id="rt2_flag2" value="<?php echo attr(isset($rspecs['rt2_pf_flag']) ? $rspecs['rt2_pf_flag'] : '0'); ?>" />
<!-- End of addition by epsdky -->
<div class="form-row mx-2">
    <div class="col-sm form-group">
        <label for='form_category'><?php echo xlt('Category'); ?>:</label>
        <select class='form-control' name='form_category' id='form_category' onchange='set_category()'>
            <?php echo $catoptions ?>
        </select>
    </div>
    <div class="col-sm form-group">
        <label for='form_title'><?php echo xlt('Title'); ?>:</label>
        <input class="form-control" type='text' size='10' name='form_title' id='form_title' value='<?php echo attr($row['pc_title'] ?? ''); ?>' title='<?php echo xla('Event title'); ?>' />
    </div>
</div>
<div class="form-row mx-2">
    <div class="col-sm form-group">
        <label for="facility"><?php echo xlt('Facility'); ?>:</label>
        <select class="form-control" name="facility" id="facility">
            <?php
            $facils = getUserFacilities($_SESSION['authUserID']);
            $qsql = sqlStatement("SELECT id, name FROM facility WHERE service_location != 0");
            while ($facrow = sqlFetchArray($qsql)) {
                if (!empty($_SESSION['authorizedUser']) || in_array($facrow, $facils)) {
                    $selected = ($facrow['id'] == $e2f) ? 'selected="selected"' : '';
                    echo "<option value='" . attr($facrow['id']) . "' $selected>" . text($facrow['name']) . "</option>";
                } else {
                    $selected = (!empty($e2f) && ($facrow['id'] == $e2f)) ? 'selected="selected"' : '';
                    echo "<option value='" . attr($facrow['id']) . "' $selected>" . text($facrow['name']) . "</option>";
                }
            }
            ?>
        </select>
    </div>
    <div class="col-sm form-group">
    <label for="billing_facility"><?php echo xlt('Billing Facility'); ?>:</label>
        <?php
        billing_facility('billing_facility', ($row['pc_billing_location'] ?? null));
        ?>
    </div>
</div>
<?php
if (empty($_GET['prov']) && empty($_GET['group'])) { ?>
    <div class="jumbotron jumbotron-fluid px-2 py-2 my-2" id="patient_details">
        <div class="form-group">
            <label for="form_patient"><?php echo xlt('Patient'); ?>:</label>
            <input class='form-control' type='text' name='form_patient' id="form_patient" style='cursor:pointer;' placeholder='<?php echo xla('Click to select'); ?>' value='<?php echo is_null($patientname) ? '' : attr($patientname); ?>' onclick='sel_patient()' title='<?php echo xla('Click to select patient'); ?>' />
            <input type='hidden' name='form_pid' value='<?php echo attr($patientid) ?>' />

            <!-- Patient phone numbers -->
            <div>
        <span class="infobox text-danger" style='font-size: 0.75rem'>
        <?php
        foreach ($patienttitle as $value) {
            if ($value != "") {
                echo text(trim($value));
            }
            if (count($patienttitle) > 1) {
                echo "<br />";
            }
        }
        ?>
        </span>
            </div>
            <?php
                // This invokes render below patient listener.
                $eventDispatcher->dispatch(AppointmentRenderEvent::RENDER_BELOW_PATIENT, new AppointmentRenderEvent($row), 10);
            ?>
        </div>
    </div> <!-- End Jumbotron !-->
    <?php
    // DOB is important for the clinic, so if it's missing give them a chance
    // to enter it right here.  We must display or hide this row dynamically
    // in case the patient-select popup is used.
    $patient_dob = trim($prow['DOB'] ?? null);
    $is_group = $groupname;
    $dobstyle = (!empty($prow) && (!$patient_dob || substr($patient_dob, 5) == '00-00') && !$is_group) ?
        '' : 'none';
    ?>
    <div class="form-row mx-2" id='dob_row' style='display: <?php echo $dobstyle ?>'>
        <div class="col-sm form-group">
            <span class="text-danger"><?php echo xlt('DOB is missing, please enter if possible'); ?>:</span>
            <input class="form-control datepicker" type='text' size='10' name='form_dob' id='form_dob' title='<?php echo xla('yyyy-mm-dd date of birth'); ?>' />
        </div>
    </div>
<?php } ?>
<?php
if ($_GET['group'] === true && $have_group_global_enabled) { ?>
    <div class="form-row mx-2" id="group_details">
        <div class="col-sm form-group">
            <label for='form_group'><?php echo xlt('Group'); ?>:</label>
            <input class='form-control' type='text' size='10' name='form_group' id="form_group" style='cursor:pointer;cursor:hand' placeholder='<?php echo xla('Click to select'); ?>' value='<?php echo is_null($groupname) ? '' : attr($groupname); ?>' onclick='sel_group()' title='<?php echo xla('Click to select group'); ?>' readonly />
            <input type='hidden' name='form_gid' value='<?php echo attr($groupid) ?>' />
        </div>
        <div class="col-sm form-group" style='font-size: 0.75rem'>
            <span class="infobox">
            <?php
            foreach ($patienttitle as $value) {
                if ($value != "") {
                    echo trim($value);
                }
                if (count($patienttitle) > 1) {
                    echo "<br />";
                }
            }
            ?>
            </span>
        </div>
    </div>
<?php } ?>
<div class="form-row mx-2">
    <div class="col-sm form-group">
     <label for="provd">
        <?php if ($_GET['group'] == true) {
            echo xlt('Coordinating Counselors');
        } else {
            echo xlt('Provider');
        } ?>:
     </label>
    <?php
    // =======================================
    // multi providers
    // =======================================
    if ($GLOBALS['select_multi_providers']) {
        //  there are two posible situations: edit and new record
        $providers_array = array();
        // this is executed only on edit ($eid)
        if ($eid) {
            if ($multiple_value) {
                // find all the providers around multiple key
                $qall = sqlStatement("SELECT pc_aid AS providers FROM openemr_postcalendar_events WHERE pc_multiple = ?", array($multiple_value));
                while ($r = sqlFetchArray($qall)) {
                    $providers_array[] = $r['providers'];
                }
            } else {
                $qall = sqlStatement("SELECT pc_aid AS providers FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
                $providers_array = sqlFetchArray($qall);
            }
        }
        // build the selection tool
        echo "<select class='form-control' name='form_provider[]' id='provd' multiple='multiple' size='5' >";
        while ($urow = sqlFetchArray($ures)) {
            echo "    <option value='" . attr($urow['id']) . "'";
            if ($userid) {
                if (in_array($urow['id'], $providers_array) || ($urow['id'] == $userid)) {
                    echo " selected";
                }
            }
            echo ">" . text($urow['lname']);
            if ($urow['fname']) {
                echo ", " . text($urow['fname']);
            }
            echo "</option>\n";
        }

        echo '</select>';

    // =======================================
    // single provider
    // =======================================
    } else {
        if ($eid) {
            // get provider from existing event
            $qprov = sqlStatement("SELECT pc_aid FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
            $provider = sqlFetchArray($qprov);
            $defaultProvider = $provider['pc_aid'];
        } else {
          // default to the currently logged-in user
            $defaultProvider = $_SESSION['authUserID'];
          // or, if we have chosen a provider in the calendar, default to them
          // choose the first one if multiple have been selected
            if (is_array($_SESSION['pc_username'])) {
                if (count($_SESSION['pc_username']) >= 1) {
                    // get the numeric ID of the first provider in the array
                    $pc_username = $_SESSION['pc_username'];
                    $firstProvider = sqlFetchArray(sqlStatement("select id from users where username=?", array($pc_username[0])));
                    $defaultProvider = $firstProvider['id'] ?? '';
                }
            }
          // if we clicked on a provider's schedule to add the event, use THAT.
            if ($userid) {
                $defaultProvider = $userid;
            }
        }
        echo "<select class='form-control' name='form_provider' id='provd'>";
        while ($urow = sqlFetchArray($ures)) {
            echo "    <option value='" . attr($urow['id']) . "'";
            if ($urow['id'] == $defaultProvider) {
                echo " selected";
            }
            echo ">" . text($urow['lname']);
            if ($urow['fname']) {
                echo ", " . text($urow['fname']);
            }
            echo "</option>\n";
        }
        echo "</select>";
    }
    ?>
     </div>
 </div> <!-- Done with providers now scheduling -->
<?php
    //Check if repeat is using the new 'days every week' mechanism.
function isDaysEveryWeek($repeat)
{
    if ($repeat == 3) {
        return true;
    } else {
        return false;
    }
}
    //Check if using the regular repeat mechanism.
function isRegularRepeat($repeat)
{
    if ($repeat == 1 || $repeat == 2) {
        return true;
    } else {
        return false;
    }
}
    /*
    If the appointment was set with the regular (old) repeat mechanism (using 'every', 'every 2', etc.), then will be
    checked when editing and will select the proper recurrence pattern. If using the new repeat mechanism, then only that box (and the proper set
    days) will be checked. That's why I had to add the functions 'isRegularRepeat' and 'isDaysEveryWeek', to check which
    repeating mechanism is being used, and load settings accordingly.
    */
?>
<div class="jumbotron jumbotron-fluid px-3 py-4 my-2">
    <div class="form-row mb-sm-2">
        <div class='col-sm-2 form-check form-check-inline'>
            <input type='radio' class='form-check-input' name='form_allday' onclick='set_allday()' value='1' id='rballday1'<?php echo ($thisduration == 1440) ? " checked" : ""; ?> />
            <label for="rballday1" class='form-check-label' id='tdallday1'><?php echo xlt('All day event'); ?></label>
        </div>
        <label class='col-sm col-form-label' for='form_date'><?php echo xlt('Date'); ?>:</label>
        <input class="col-sm-2 form-control datepicker" type='text' size='10' name='form_date' id='form_date' value='<?php echo attr(oeFormatShortDate($date)) ?>' title='<?php echo xla('event date or starting date'); ?>' onchange='dateChanged()' />
        <div class='col-sm form-check form-check-inline'>
            <input class="form-check-input" type='radio' name='form_allday' onclick='set_allday()' value='0' id='rballday2'<?php echo ($thisduration != 1440) ? " checked " : ""; ?> />
            <label class="form-check-label" for="rballday2" id='tdallday2'><?php echo xlt('Time'); ?></label>
        </div>
        <input class='col-sm form-control' type='text' size='2' name='form_hour' value='<?php echo attr($starttimeh) ?>' title='<?php echo xla('Event start time'); ?>' />
        <input class='col-sm form-control' type='text' size='2' name='form_minute' value='<?php echo attr($starttimem) ?>' title='<?php echo xla('Event start time'); ?>' />
        <?php if ($GLOBALS['time_display_format'] == 1) : ?>
        <select class='input-sm' name='form_ampm' title='<?php echo xla("Note: 12:00 noon is PM, not AM"); ?>'>
            <option value='1'><?php echo xlt('AM'); ?></option>
            <option value='2'<?php echo ($startampm == '2') ? " selected" : ""; ?>><?php echo xlt('PM'); ?></option>
        </select>
        <?php endif ?>
        <label class='col-sm col-form-label' id='tdallday4'><?php echo xlt('duration'); ?></label>
        <input class="col-sm form-control" id='tdallday5' type='text' size='4' name='form_duration' value='<?php echo attr($thisduration) ?>' title='<?php echo xla('Event duration in minutes'); ?>' />
    </div>
    <div class="form-row mb-sm-2">
        <div class="col-sm form-check-inline">
            <input class='form-check-input' type='checkbox' name='form_repeat' id="form_repeat" onclick='set_repeat(this)' value='1'<?php echo (isRegularRepeat($repeats)) ? " checked" : ""; ?>/>
            <label class='form-check-label' id='tdrepeat1'><?php echo xlt('Repeats'); ?></label>
        </div>
        <input type='hidden' name='form_repeat_exdate' id='form_repeat_exdate' value='<?php echo attr($repeatexdate ?? ''); ?>' />
        <!-- dates excluded from the repeat -->
        <select class='col-sm form-control form-control-sm' name='form_repeat_freq' title='<?php echo xla('Every, every other, every 3rd, etc.'); ?>'>
            <?php
            foreach (array(1 => xl('every'), 2 => xl('2nd{{every}}'), 3 => xl('3rd{{every}}'), 4 => xl('4th{{every}}'), 5 => xl('5th{{every}}'), 6 => xl('6th{{every}}')) as $key => $value) {
                echo "<option value='" . attr($key) . "'";
                if ($key == $repeatfreq && isRegularRepeat($repeats)) {
                    echo " selected";
                }
                echo ">" . text($value) . "</option>\n";
            }
            ?>
        </select>
        <select class='col-sm form-control form-control-sm' name='form_repeat_type'>
            <?php
            // See common.api.php for these. Options 5 and 6 will be dynamically filled in
            // when the start date is set.
            foreach (array(0 => xl('day'), 4 => xl('workday'), 1 => xl('week'), 2 => xl('month'), 3 => xl('year'), 5 => '?', 6 => '?') as $key => $value) {
                echo "<option value='" . attr($key) . "'";
                if ($key == $repeattype && isRegularRepeat($repeats)) {
                    echo " selected";
                }
                echo ">" . text($value) . "</option>\n";
            }
            ?>
        </select>
        <label class='col-sm col-form-label' id='tdrepeat2'><?php echo xlt('until date'); ?></label>
        <input class="col-sm form-control form-control-sm datepicker" type='text' size='10' name='form_enddate' id='form_enddate' value='<?php echo attr(oeFormatShortDate($recurrence_end_date ?? '')) ?>' title='<?php echo xla('last date of this event'); ?>' />
        <?php
        if (!empty($repeatexdate)) {
            $tmptitle = "The following dates are excluded from the repeating series";
            if ($multiple_value) {
                $tmptitle .= " for one or more providers:\n";
            } else {
                $tmptitle .= "\n";
            }
            $max = $GLOBALS['number_of_ex_appts_to_show'];
            $exdates = explode(",", $repeatexdate);
            if (!empty($exdates)) {
                $exdates = array_slice($exdates, 0, $max, true);
            }
            foreach ($exdates as $exdate) {
                $tmptitle .= date("d M Y", strtotime($exdate)) . "\n";
            }
            echo "<a href='#' title='" . attr($tmptitle) . "' alt='" . attr($tmptitle) . "'><img src='../../pic/warning.gif' title='" . attr($tmptitle) . "' alt='*!*' class='border-0'/></a>";
        }
        ?>
    </div>
    <!-- Days of Week -->
    <div class="form-row" id="days_every_week_row">
        <div class="col-sm-4 form-check-inline">
            <input class="form-check-input" type='checkbox' id='days_every_week' name='days_every_week' onclick='set_days_every_week()' <?php echo (isDaysEveryWeek($repeats)) ? " checked" : ""; ?>/>
            <label class="form-check-label" for="days_every_week" id="days_label"><?php echo xlt('Days Of Week') . ": "; ?></label>
        </div>
        <div class="col-sm input-group" id="days">
            <?php
            foreach (
                array(1 => xl('Su{{Sunday}}'), 2 => xl('Mo{{Monday}}'), 3 => xl('Tu{{Tuesday}}'), 4 => xl('We{{Wednesday}}'),
                5 => xl('Th{{Thursday}}'), 6 => xl('Fr{{Friday}}'), 7 => xl('Sa{{Saturday}}')) as $key => $value
            ) {
                echo "<div class='form-check-inline'><input class='form-check-input' type='checkbox' name='day_" . attr($key) . "'";
                //Checks appropriate days according to days in recurrence string.
                if (in_array($key, explode(',', $repeatfreq)) && isDaysEveryWeek($repeats)) {
                    echo " checked";
                }
                echo " /><label class='form-check-label'>" . text($value) . "</label></div>\n";
            }
            ?>
        </div>
    </div>
</div>
<div class="form-row mx-2">
    <div class="col-sm form-group" <?php echo isset($_GET['eid']) ? '' : 'hidden'; ?>>
        <!-- Status Select -->
        <label id='title_apptstatus'><?php echo xlt('Status'); ?>:</label>
        <label id='title_prefcat' class='font-weight-bold' style='display:none'><?php echo xlt('Pref Cat'); ?>:</label>
        <?php
        if ($_GET['group'] != true) {
            // Check if user has permission to create encounters for patient events
            $hasEncounterPermission = AclMain::aclCheckForm('newpatient', '', array('write', 'addonly'));
            if (!$hasEncounterPermission) {
                echo '<div class="alert alert-warning" style="font-size: 0.8rem;">';
                echo xlt('Note: You do not have permission to create encounters. The "Arrived" status will be disabled.');
                echo '</div>';
            }
            generate_form_field(array('data_type' => 1, 'field_id' => 'apptstatus', 'list_id' => 'apptstat', 'empty_title' => 'SKIP'), ($row['pc_apptstatus'] ?? null));
        } else {
            generate_form_field(array('data_type' => 1, 'field_id' => 'apptstatus', 'list_id' => 'groupstat', 'empty_title' => 'SKIP'), ($row['pc_apptstatus'] ?? null));
        }
        ?>
        <!-- The following list will be invisible unless this is an In Office
         event, in which case form_apptstatus (above) is to be invisible. -->
        <select class='form-control form-control-sm' name='form_prefcat' style='display:none' title='<?php echo xla('Preferred Event Category'); ?>'>
            <?php echo $prefcat_options ?>
        </select>
    </div>
    <iframe style="display:none;" id="encounterPopup"></iframe>

<?php
if (empty($_GET['prov'])) { ?>
    <div class="col-sm form-group" style="display:none;">
        <label><?php echo xlt('Room Number'); ?>:</label>
        <?php
            echo generate_select_list('form_room', 'patient_flow_board_rooms', $pcroom, xl('Room Number'));
        ?>
    </div>
    <?php } ?>
</div><!-- status row -->
<?php 
if(isset($formId) && isset($groupid) && $groupid !== '0'){
?>
    <div class="form-row mx-2">
    <div class="col-sm form-group" <?php echo isset($_GET['eid']) ? '' : 'hidden'; ?>>
        <!-- Status Select -->
        <input class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-secondary" type='button' id='attendance'
            value='<?php echo xla('Group Attendance'); ?>' />

    </div>
</div>
<?php
}
?>

<?php 
if(isset($formId) && isset($patientid) && $patientid !== ''){
?>
    <div class="form-row mx-2">
    <div class="col-sm form-group" <?php echo isset($_GET['eid']) ? '' : 'hidden'; ?>>
        <!-- Status Select -->
        <input class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-secondary" type='button' id='editEncounter'
            value='<?php echo xla('Edit Encounter'); ?>' />

    </div>
</div>
<?php
}
?>

<?php 
if(isset($formId)){
?>
    <div class="form-row mx-2">
    <div class="col-sm form-group" <?php echo isset($_GET['eid']) ? '' : 'hidden'; ?>>
        <!-- Status Select -->
        <input class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-secondary" type='button' id='syncFeeSheet'
            value='<?php echo xla('Sync'); ?>' />

    </div>
</div>
<?php
}
?>
<?php 
if(isset($eid) && $eid && isset($is_synced) && $is_synced){
?>
    <div class="form-row mx-2" id="processBillingContainer">
    <div class="col-sm form-group">
        <!-- Billing Process Button -->
        <input class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-primary" type='button' id='processBilling'
            value='<?php echo xla('Process Billing'); ?>' />

    </div>
</div>
<?php
}
?>

<div class="form-row mx-2">
    <div class="col-sm form-group">
        <label><?php echo xlt('Comments'); ?>:</label>
        <input class='form-control' type='text' name='form_comments' value='<?php echo attr($hometext); ?>' title='<?php echo xla('Optional information about this event'); ?>' />
    </div>
    <div class="col-sm form-group">
        <label><?php echo xlt('Program'); ?>:</label>
        <select class='form-control' name='form_program' id='form_program'>
            <option value=""><?php echo xlt('-- Select --'); ?></option>
            <?php foreach ($program_options as $option) { ?>
                <option value="<?php echo attr($option['option_id']);?>" <?php echo (isset($current_program) && $current_program == $option['option_id']) ? 'selected' : ''; ?>><?php echo text($option['title']);?></option>
            <?php } ?>
        </select>
    </div>
</div>
<div style="display: none;" class="form-row mx-2">
    <div class="col-sm form-group">
	<label><?php echo xlt('Video Channel'); ?>:</label>

	<?php
	$videoChannel = '';
	if($eid) {
		$getVideoChannel = sqlQuery("select pc_video_channel from openemr_postcalendar_events where pc_eid = ?", [$eid]);
		$videoChannel = $getVideoChannel['pc_video_channel'];
	}
	$getVideoChannels = sqlStatement("select option_id, title from list_options where list_id = ? order by seq asc",["video_channel"]);
	?>

	<select class='form-control' name='form_video_channel' id='form_video_channel'>
	   <?php
	   while($row = sqlFetchArray($getVideoChannels)) {
	   ?>
		   <option value = '<?php echo $row["option_id"]?>' <?php echo (($videoChannel == $row["option_id"]) ? "selected" : "");?>><?php echo $row["title"];?></option>
	   <?php
	   }
	   ?>
        </select>
    </div>
</div>

<div class="form-row mx-2">
    <div id="recurr_popup" class="col-sm input-group alert bg-warning text-left" style="display: none; position: relative; max-width: 400px;">
        <p class="lead small font-weight-bold" style="font-size: 16px;"><?php echo xlt('Option one, apply the changes to only the Current event. Option two, apply to this event and all Future occurrences?') ?></p>
        <br />
        <input type="button" class="btn btn-primary" id="recurr_cancel" value="<?php echo xla('Cancel'); ?>" />
        <input type="button" class="btn btn-primary" id="future_events" value="<?php echo xla('Current & Future'); ?>" />
        <input type="button" class="btn btn-primary" id="current_event" value="<?php echo xla('Current'); ?>" />
    </div>
</div>
<div class="form-row mx-2 mt-3">
    <input class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-primary" type='button' name='form_save' id='form_save' value='<?php echo xla('Save'); ?>' />
    <input class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-danger" type='button' name='form_delete' id='form_delete' value='<?php echo xla('Delete'); ?>'<?php echo (!$eid) ? " disabled" : ""; ?> />
    <input class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-secondary" type='button' id='cancel' onclick="dlgclose()" value='<?php echo xla('Cancel'); ?>' />
    <input hidden class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-secondary" type='button' name='form_duplicate' id='form_duplicate' value='<?php echo xla('Create Duplicate'); ?>' />
</div>
<?php if ($informant) {
    echo "<label><p class='text'>" . xlt('Last update by') . " " .
    text($informant) . " " . xlt('on') . " " . text($row['pc_time']) . "</p></label>\n";
} ?>

</form><!-- This ends our form. The rest is action items-->

</div> <!-- top container wrapper -->

<!-- form support functions-->
<script>
/* Form init functions */
<?php if ($eid) { ?>
    set_display();
<?php } else { ?>
    set_category();
<?php } ?>
set_allday();
set_repeat();
set_days_every_week();
/* and get it on with some javascript */
$(function () {
    $("#form_save").click(function (e) {
        validateform(e, "save");
    });
    $("#form_duplicate").click(function (e) {
        validateform(e, "duplicate");
    });
    $("#find_available").click(function () {
        find_available('');
    });
    $("#form_delete").click(function () {
        deleteEvent();
    });
    // buttons affecting the modification of a repeating event
    $("#all_events").click(function () {
        $("#recurr_affect").val("all");
        EnableForm();
        SubmitForm();
    });
    $("#future_events").click(function () {
        $("#recurr_affect").val("future");
        EnableForm();
        SubmitForm();
    });
    $("#current_event").click(function () {
        $("#recurr_affect").val("current");
        EnableForm();
        SubmitForm();
    });
    $("#recurr_cancel").click(function () {
        $("#recurr_affect").val("");
        EnableForm();
        HideRecurrPopup();
    });

    // Initialize repeat options.
    dateChanged();

    $('.datepicker').datetimepicker({
        <?php $datetimepicker_timepicker = false; ?>
        <?php $datetimepicker_showseconds = false; ?>
        <?php $datetimepicker_formatInput = true; ?>
        <?php require($GLOBALS['srcdir'] . '/js/xl/jquery-datetimepicker-2-5-4.js.php'); ?>
        <?php // can add any additional javascript settings to datetimepicker here; need to prepend first setting with a comma ?>
    });
    // add wanted classes to api generated elements.
    $("#form_apptstatus").addClass('form-control-sm');
    $("#form_room").addClass('form-control-sm');
    $(".current a").addClass('active');
});

function are_days_checked(){
    var days = document.getElementById("days").getElementsByTagName('input');
    var counter = 0;
    for(var i=0; i < days.length; i++){
       if(days[i].checked){
           counter++;
       }
    }
    return counter;
}

/*
* validation on the form with new client side validation (using validate.js).
* this enable to add new rules for this form in the pageValidation list.
* */
var collectvalidation = <?php echo $collectthis; ?>;
function validateform(event,valu){
    $('#form_save').attr('disabled', true);
    //Make sure if days_every_week is checked that at least one weekday is checked.
    if($('#days_every_week').is(':checked') && !are_days_checked()){
        alert('<?php echo xls("Must choose at least one day!"); ?>');
        $('#form_save').attr('disabled', false);
        return false;
    }

    <?php if (!$GLOBALS['allow_early_check_in']) { ?>
        //Prevent from user to change status to Arrive before the time
        //Dependent in globals setting - allow_early_check_in
        if($('#form_apptstatus').val() == '@' && new Date(DateToYYYYMMDD_js($('#form_date').val())).getTime() > new Date().getTime()){
            alert('<?php echo xls("You can not change status to 'Arrive' before the appointment's time") . '.'; ?>');
            $('#form_save').attr('disabled', false);
            return false;
        }
    <?php } ?>

    // Prevent saving with "Arrived" (patient) or "Took Place" (group) status without an encounter
    var selectedStatus = $('#form_apptstatus').val();
    var isGroupEvent = groupid && groupid !== 0;
    var requiresEncounter = (!isGroupEvent && selectedStatus === arrivedStatusValue) || 
                          (isGroupEvent && selectedStatus === tookPlaceStatusValue);
    
    // Temporary disabled
    // if (requiresEncounter && (currentEncounterId === null || currentEncounterId === undefined)) {
    //     if (!isGroupEvent) {
    //         alert('<?php echo xls("You must create an encounter before setting the status to Arrived. Please use the Add Encounter button first."); ?>');
    //     } else {
    //         alert('<?php echo xls("You must create a group encounter before setting the status to Took Place. Please use the Add Group Encounter button first."); ?>');
    //     }
    //     $('#form_save').attr('disabled', false);
    //     return false;
    // }

    //add rule if choose repeating event
    if ($('#form_repeat').is(':checked') || $('#days_every_week').is(':checked')){

        var format = '<?php echo DateFormatRead('validateJS'); ?>';

        collectvalidation.form_enddate = {
            datetime: {
                dateOnly: true,
                earliest: $('#form_date').val(),
                format: format,
                message: "An end date later than the start date is required for repeated events!"
            },
            presence: true
        }
    } else {
        if(typeof (collectvalidation) != 'undefined'){
            delete collectvalidation.form_enddate;
        }
    }


    <?php
    if ($GLOBALS['select_multi_providers']) {
        ?>
    //If multiple providers is enabled, create provider validation (Note: if no provider is chosen it causes bugs when deleting recurrent events).
    if(typeof (collectvalidation) == 'undefined'){
        collectvalidation = {form_provider:{presence: true}};
    }
    else{
        collectvalidation.form_provider = {presence: true};
    }
        <?php
    }
    ?>

    var submit = submitme(1, event, 'theform', collectvalidation);
    if(!submit)return $('#form_save').attr('disabled', false);

    $('#form_action').val(valu);

    <?php if ($repeats) : ?>
    // existing repeating events need additional prompt
    if ($("#recurr_affect").val() == "") {
        DisableForm();
        // show the current/future/all DIV for the user to choose one
        $("#recurr_popup").css("display", "");
        $('#form_save').attr('disabled', false);
        return false;
    }
    <?php endif; ?>

    SubmitForm();
}

// disable all the form elements outside the recurr_popup
function DisableForm() {
    $("#theform").children().attr("disabled", "true");
}

function EnableForm() {
    $("#theform").children().removeAttr("disabled");
}

// hide the recurring popup DIV
function HideRecurrPopup() {
    $("#recurr_popup").css("display", "none");
}

function deleteEvent() {
    if (confirm("<?php echo addslashes(xl('Deleting this event cannot be undone. It cannot be recovered once it is gone. Are you sure you wish to delete this event?')); ?>")) {
        $('#form_action').val("delete");

        <?php if ($repeats) : ?>
        // existing repeating events need additional prompt
        if ($("#recurr_affect").val() == "") {
            DisableForm();
            // show the current/future/all DIV for the user to choose one
            $("#recurr_popup").css("display", "");
            return false;
        }
        <?php endif; ?>

        return SubmitForm();
    }
    return false;
}

function SubmitForm() {
    var f = document.forms[0];
    top.restoreSession();
    f.submit();
    return true;
}
</script>
<script src="<?php echo $GLOBALS['web_root'] ?>/library/js/CustomTemplateLoader.js"></script>
</body>
</html>
