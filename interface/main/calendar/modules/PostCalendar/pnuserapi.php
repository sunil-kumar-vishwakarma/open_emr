<?php

/**
 * API for the calendar
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @copyright Copyright (c) 2002 The PostCalendar Team
 * @copyright Copyright (c) 2021 Brady Miller <brady.g.miller@gmail.com>
 * @author    The PostCalendar Team
 * @author    Brady Miller <brady.g.miller@gmail.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
*/

use OpenEMR\Services\UserService;
use OpenEMR\Events\Appointments\CalendarFilterEvent;
use OpenEMR\Events\Appointments\CalendarUserGetEventsFilter;
use OpenEMR\Events\Core\ScriptFilterEvent;
use OpenEMR\Events\Core\StyleFilterEvent;

if (!defined('__POSTCALENDAR__')) {
    @define('__POSTCALENDAR__', 'PostCalendar');
}

/**
 *  $Id$
 *
 *  PostCalendar::PostNuke Events Calendar Module
 *  Copyright (C) 2002  The PostCalendar Team
 *  http://postcalendar.tv
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
 *
 *  To read the license please read the docs/license.txt or visit
 *  http://www.gnu.org/copyleft/gpl.html
 *
 */

//=========================================================================
//  Require utility classes
//=========================================================================

require_once($GLOBALS['fileroot'] . "/library/patient.inc");
require_once($GLOBALS['fileroot'] . "/library/group.inc");
require_once($GLOBALS['fileroot'] . "/library/encounter_events.inc.php");
$pcModInfo = pnModGetInfo(pnModGetIDFromName(__POSTCALENDAR__));
$pcDir = pnVarPrepForOS($pcModInfo['directory']);
require_once("modules/$pcDir/common.api.php");
unset($pcModInfo, $pcDir);

// ── Calendar Load Diagnostics ─────────────────────────────────────────────────
// Populated during each calendar request; consumed by _cal_diag_popup_html().
if (!isset($GLOBALS['_cal_diag'])) {
    $GLOBALS['_cal_diag'] = [
        'total_start'       => 0.0,
        'total_ms'          => 0.0,
        'query_ms'          => 0.0,
        'fetch_ms'          => 0.0,
        'php_calc_ms'       => 0.0,
        'render_ms'         => 0.0,
        'events_fetch_ms'   => 0.0,
        'provider_query_ms' => 0.0,
        'provider_rows'     => 0,
        'row_count'         => 0,
        'total_events'      => 0,
        'viewtype'          => '',
        'date_range'        => '',
        'far_future'        => [],
    ];
}
// ─────────────────────────────────────────────────────────────────────────────

/**
 *  postcalendar_userapi_buildView
 *
 *  Builds the calendar display
 *  @param string $Date mm/dd/yyyy format (we should use timestamps)
 *  @return string generated html output
 *  @access public
 */
function postcalendar_userapi_buildView($args)
{
    $GLOBALS['_cal_diag']['total_start'] = microtime(true);   // ← DIAG: wall-clock start
    $print = pnVarCleanFromInput('print');
    $show_days = pnVarCleanFromInput('show_days');
    extract($args);
    unset($args);
    $schedule_start = $GLOBALS['schedule_start'];
    $schedule_end = $GLOBALS['schedule_end'];

    // $times is an array of associative arrays, where each sub-array
    // has keys 'hour', 'minute' and 'mer'.
    //
    $times = array();

    // For each hour in the schedule...
    //
    for ($blocknum = $schedule_start; $blocknum <= $schedule_end; $blocknum++) {
        $mer = ($blocknum >= 12) ? 'pm' : 'am';

        // $minute is an array of time slot strings within this hour.
        $minute = array('00');

        for ($minutes = $GLOBALS['calendar_interval']; $minutes <= 60; $minutes += $GLOBALS['calendar_interval']) {
            if ($minutes <= '9') {
                $under_ten = "0" . $minutes;
                array_push($minute, "$under_ten");
            } elseif ($minutes >= '60') {
                break;
            } else {
                array_push($minute, "$minutes");
            }
        }

        foreach ($minute as $m) {
            array_push($times, array("hour" => $blocknum, "minute" => $m, "mer" => $mer));
        }
    }

    //=================================================================
    //  get the module's information
    //=================================================================
    $modinfo = pnModGetInfo(pnModGetIDFromName(__POSTCALENDAR__));
    $pcDir = $modinfo['directory'];
    unset($modinfo);

    //=================================================================
    //  grab the for post variable
    //=================================================================
    // $pc_username = pnVarCleanFromInput('pc_username');
    $pc_username = $_SESSION['pc_username'] ?? ''; // from Michael Brinson 2006-09-19
    $category = pnVarCleanFromInput('pc_category');
    $topic    = pnVarCleanFromInput('pc_topic');

    //=================================================================
    //  set the correct date
    //=================================================================
    $Date = postcalendar_getDate();

    //=================================================================
    //  get the current view
    //=================================================================
    if (!isset($viewtype)) {
        $viewtype = 'month';
    }

    //=================================================================
    //  Find out what Template we're using
    //=================================================================
    $template_name = _SETTING_TEMPLATE;
    if (!isset($template_name)) {
        $template_name = 'default';
    }

    //=================================================================
    //  Find out what Template View to use
    //=================================================================
    $template_view = pnVarCleanFromInput('tplview');
    if (!isset($template_view)) {
        $template_view = 'default';
    }

    //=================================================================
    //  See if the template view exists
    //=================================================================
    if (!file_exists("modules/$pcDir/pntemplates/$template_name/views/$viewtype/$template_view.html")) {
        $template_view_load = 'default';
    } else {
        $template_view_load = pnVarPrepForOS($template_view);
    }

    //=================================================================
    //  Grab the current theme information
    //=================================================================
    global $bgcolor1, $bgcolor2, $bgcolor3, $bgcolor4, $bgcolor5, $bgcolor6, $textcolor1, $textcolor2;

    //=================================================================
    //  Insert necessary JavaScript into the page
    //=================================================================
    $output = pnModAPIFunc(__POSTCALENDAR__, 'user', 'pageSetup');

    //=================================================================
    //  Setup Smarty Template Engine
    //=================================================================
    $tpl = new pcSmarty();

    //if(!$tpl->is_cached("$template_name/views/$viewtype/$template_view_load.html",$cacheid)) {
    //diable caching completely
    if (true) {
        //=================================================================
        //  Let's just finish setting things up
        //=================================================================
        $the_year   = substr($Date, 0, 4);
        $the_month  = substr($Date, 4, 2);
        $the_day    = substr($Date, 6, 2);
        $last_day = Date_Calc::daysInMonth($the_month, $the_year);

        //=================================================================
        //  populate the template object with information for
        //  Month Names, Long Day Names and Short Day Names
        //  as translated in the language files
        //  (may be adding more here soon - based on need)
        //=================================================================
        $pc_month_names = array(_CALJAN,_CALFEB,_CALMAR,_CALAPR,_CALMAY,_CALJUN,
            _CALJUL,_CALAUG,_CALSEP,_CALOCT,_CALNOV,_CALDEC);

        $pc_short_day_names = array(_CALSUNDAYSHORT, _CALMONDAYSHORT,
            _CALTUESDAYSHORT, _CALWEDNESDAYSHORT,
            _CALTHURSDAYSHORT, _CALFRIDAYSHORT,
            _CALSATURDAYSHORT);

        $pc_long_day_names = array(_CALSUNDAY, _CALMONDAY,
            _CALTUESDAY, _CALWEDNESDAY,
            _CALTHURSDAY, _CALFRIDAY,
            _CALSATURDAY);
        //=================================================================
        //  here we need to set up some information for later
        //  variable creation.  This helps us establish the correct
        //  date ranges for each view.  There may be a better way
        //  to handle all this, but my brain hurts, so your comments
        //  are very appreciated and welcomed.
        //=================================================================
        switch (_SETTING_FIRST_DAY_WEEK) {
            case _IS_MONDAY:
                $pc_array_pos = 1;
                $first_day  = date('w', mktime(0, 0, 0, $the_month, 0, $the_year));
                $week_day   = date('w', mktime(0, 0, 0, $the_month, $the_day - 1, $the_year));
                $end_dow    = date('w', mktime(0, 0, 0, $the_month, $last_day, $the_year));
                if ($end_dow != 0) {
                    $the_last_day = $last_day + (7 - $end_dow);
                } else {
                    $the_last_day = $last_day;
                }
                break;
            case _IS_SATURDAY:
                $pc_array_pos = 6;
                $first_day  = date('w', mktime(0, 0, 0, $the_month, 2, $the_year));
                $week_day   = date('w', mktime(0, 0, 0, $the_month, $the_day + 1, $the_year));
                $end_dow    = date('w', mktime(0, 0, 0, $the_month, $last_day, $the_year));
                if ($end_dow == 6) {
                    $the_last_day = $last_day + 6;
                } elseif ($end_dow != 5) {
                    $the_last_day = $last_day + (5 - $end_dow);
                } else {
                    $the_last_day = $last_day;
                }
                break;
            case _IS_SUNDAY:
            default:
                $pc_array_pos = 0;
                $first_day  = date('w', mktime(0, 0, 0, $the_month, 1, $the_year));
                $week_day   = date('w', mktime(0, 0, 0, $the_month, $the_day, $the_year));
                $end_dow    = date('w', mktime(0, 0, 0, $the_month, $last_day, $the_year));
                if ($end_dow != 6) {
                    $the_last_day = $last_day + (6 - $end_dow);
                } else {
                    $the_last_day = $last_day;
                }
                break;
        }

        // passing the times array to the tpl the times array is for the days schedule
        $tpl->assign_by_ref("times", $times);
        // load the table width to the template
        // $tpl->assign("day_td_width",$GLOBALS['day_view_td_width']);

        //=================================================================
        //  Week View is a bit of a pain in the ass, so we need to
        //  do some extra setup for that view.  This section will
        //  find the correct starting and ending dates for a given
        //  seven day period, based on the day of the week the
        //  calendar is setup to run under (Sunday, Saturday, Monday)
        //=================================================================
        $first_day_of_week = sprintf('%02d', $the_day - $week_day);
        $week_first_day = date('m/d/Y', mktime(0, 0, 0, $the_month, $first_day_of_week, $the_year));
        list($week_first_day_month, $week_first_day_date, $week_first_day_year) = explode('/', $week_first_day);
        $week_first_day_month_name = pnModAPIFunc(
            __POSTCALENDAR__,
            'user',
            'getmonthname',
            array('Date' => mktime(0, 0, 0, $week_first_day_month, $week_first_day_date, $week_first_day_year))
        );
        $week_last_day = date('m/d/Y', mktime(0, 0, 0, $the_month, $first_day_of_week + 6, $the_year));
        list($week_last_day_month, $week_last_day_date, $week_last_day_year) = explode('/', $week_last_day);
        $week_last_day_month_name = pnModAPIFunc(
            __POSTCALENDAR__,
            'user',
            'getmonthname',
            array('Date' => mktime(0, 0, 0, $week_last_day_month, $week_last_day_date, $week_last_day_year))
        );

        $week_view_start = date('Y-m-d', mktime(0, 0, 0, $the_month, $first_day_of_week, $the_year));
        $week_view_end = date('Y-m-d', mktime(0, 0, 0, $the_month, $first_day_of_week + 6, $the_year));

        //=================================================================
        //  Setup some information so we know the actual month's dates
        //  also get today's date for later use and highlighting
        //=================================================================
        $month_view_start = date('Y-m-d', mktime(0, 0, 0, $the_month, 1, $the_year));
        $month_view_end   = date('Y-m-t', mktime(0, 0, 0, $the_month, 1, $the_year));
        $today_date = postcalendar_today('%Y-%m-%d');

        //=================================================================
        //  Setup the starting and ending date ranges for pcGetEvents()
        //=================================================================
        switch ($viewtype) {
            case 'day':
                $starting_date = date('m/d/Y', mktime(0, 0, 0, $the_month, $the_day, $the_year));
                $ending_date   = date('m/d/Y', mktime(0, 0, 0, $the_month, $the_day, $the_year));
                break;
            case 'week':
                $starting_date = "$week_first_day_month/$week_first_day_date/$week_first_day_year";
                $ending_date   = "$week_last_day_month/$week_last_day_date/$week_last_day_year";
                $calendarView  = Date_Calc::getCalendarWeek(
                    $week_first_day_date,
                    $week_first_day_month,
                    $week_first_day_year,
                    '%Y-%m-%d'
                );
                break;
            case 'month':
                $starting_date = date('m/d/Y', mktime(0, 0, 0, $the_month, 1 - $first_day, $the_year));
                $ending_date   = date('m/d/Y', mktime(0, 0, 0, $the_month, $the_last_day, $the_year));
                $calendarView  = Date_Calc::getCalendarMonth($the_month, $the_year, '%Y-%m-%d');
                break;
            case 'year':
                $starting_date = date('m/d/Y', mktime(0, 0, 0, 1, 1, $the_year));
                $ending_date   = date('m/d/Y', mktime(0, 0, 0, 1, 1, $the_year + 1));
                $calendarView  = Date_Calc::getCalendarYear($the_year, '%Y-%m-%d');
                break;
        }


        //=================================================================
        //  Identify the Providers whose schedules we should load
        //=================================================================

                //==================================
                //FACILITY FILTERING (CHEMED)
        $userService = new UserService();
        $_cal_t_prov = microtime(true);                              // ← DIAG
        if ($_SESSION['pc_facility']) {
            $provinfo = $userService->getUsersForCalendar($_SESSION['pc_facility']);
            if (!$provinfo) {
                $provinfo = $userService->getUserForCalendar($_SESSION['authUserID']);
            }
        } else {
            $provinfo = $userService->getUsersForCalendar();
        }
        $GLOBALS['_cal_diag']['provider_query_ms'] = round((microtime(true) - $_cal_t_prov) * 1000, 2); // ← DIAG
        $GLOBALS['_cal_diag']['provider_rows']     = count($provinfo);                                   // ← DIAG

                //EOS FACILITY FILTERING (CHEMED)
                //==================================

        $single = array();
                $provIDs = array();  // array of numeric provider IDs

        // filter the display on the requested username, the provinfo array is
        // used to build columns in the week view.

        foreach ($provinfo as $provider) {
            if (is_array($pc_username)) {
                foreach ($pc_username as $uname) {
                    if (!empty($pc_username) && $provider['username'] == $uname) {
                        array_push($single, $provider);
                        array_push($provIDs, $provider['id']);
                    }
                }
            } else {
                if (!empty($pc_username) && $provider['username'] == $pc_username) {
                    array_push($single, $provider);
                    array_push($provIDs, $provider['id']);
                }
            }
        }

        if ($single != null) {
            $provinfo = $single;
        }

        //=================================================================
        //  Load the events
        //=================================================================
        $GLOBALS['_cal_diag']['viewtype']   = $viewtype ?? '';                    // ← DIAG
        $GLOBALS['_cal_diag']['date_range'] = ($starting_date ?? '') . ' → ' . ($ending_date ?? ''); // ← DIAG
        if ($viewtype != 'year') {
            $_cal_t_fetch = microtime(true);                                       // ← DIAG
            $eventsByDate =& postcalendar_userapi_pcGetEvents(array('start' => $starting_date,'end' => $ending_date, 'viewtype' => $viewtype, 'provider_id' => $provIDs));
            $GLOBALS['_cal_diag']['events_fetch_ms'] = round((microtime(true) - $_cal_t_fetch) * 1000, 2); // ← DIAG
            // Count events placed in the view (numeric keys only; skip 'blocks')
            $_diag_evt_total = 0;
            foreach ($eventsByDate as $_diag_day) {
                if (is_array($_diag_day)) {
                    foreach (array_keys($_diag_day) as $_diag_k) {
                        if (is_int($_diag_k)) {
                            $_diag_evt_total++;
                        }
                    }
                }
            }
            $GLOBALS['_cal_diag']['total_events'] = $_diag_evt_total;             // ← DIAG
        } else {
            $eventsByDate = array();
        }


        //=================================================================
        //  Create an array with the day names in the correct order
        //=================================================================
        $daynames = array();
        $numDays = count($pc_long_day_names);
        for ($i = 0; $i < $numDays; $i++) {
            if ($pc_array_pos >= $numDays) {
                $pc_array_pos = 0;
            }

            array_push($daynames, $pc_long_day_names[$pc_array_pos]);
            $pc_array_pos++;
        }

        unset($numDays);
        $sdaynames = array();
        $numDays = count($pc_short_day_names);
        for ($i = 0; $i < $numDays; $i++) {
            if ($pc_array_pos >= $numDays) {
                $pc_array_pos = 0;
            }

            array_push($sdaynames, $pc_short_day_names[$pc_array_pos]);
            $pc_array_pos++;
        }

        unset($numDays);

        //=================================================================
        //  Prepare some values for the template
        //=================================================================
        $prev_month = Date_Calc::beginOfPrevMonth(1, $the_month, $the_year, '%Y%m%d');
        $next_month = Date_Calc::beginOfNextMonth(1, $the_month, $the_year, '%Y%m%d');

        $pc_prev = pnModURL(
            __POSTCALENDAR__,
            'user',
            'view',
            array('tplview' => $template_view,
            'viewtype' => 'month',
            'Date' => $prev_month,
            'pc_username' => $pc_username,
            'pc_category' => $category,
            'pc_topic' => $topic)
        );

        $pc_next = pnModURL(
            __POSTCALENDAR__,
            'user',
            'view',
            array('tplview' => $template_view,
            'viewtype' => 'month',
            'Date' => $next_month,
            'pc_username' => $pc_username,
            'pc_category' => $category,
            'pc_topic' => $topic)
        );

        $prev_day = Date_Calc::prevDay($the_day, $the_month, $the_year, '%Y%m%d');
        $next_day = Date_Calc::nextDay($the_day, $the_month, $the_year, '%Y%m%d');
        $pc_prev_day = pnModURL(
            __POSTCALENDAR__,
            'user',
            'view',
            array('tplview' => $template_view,
            'viewtype' => 'day',
            'Date' => $prev_day,
            'pc_username' => $pc_username,
            'pc_category' => $category,
            'pc_topic' => $topic)
        );

        $pc_next_day = pnModURL(
            __POSTCALENDAR__,
            'user',
            'view',
            array('tplview' => $template_view,
            'viewtype' => 'day',
            'Date' => $next_day,
            'pc_username' => $pc_username,
            'pc_category' => $category,
            'pc_topic' => $topic)
        );

        $prev_week = date('Ymd', mktime(0, 0, 0, $week_first_day_month, $week_first_day_date - 7, $week_first_day_year));
        $next_week = date('Ymd', mktime(0, 0, 0, $week_last_day_month, $week_last_day_date + 1, $week_last_day_year));
        $pc_prev_week = pnModURL(
            __POSTCALENDAR__,
            'user',
            'view',
            array('viewtype' => 'week',
            'Date' => $prev_week,
            'pc_username' => $pc_username,
            'pc_category' => $category,
            'pc_topic' => $topic)
        );
        $pc_next_week = pnModURL(
            __POSTCALENDAR__,
            'user',
            'view',
            array('viewtype' => 'week',
            'Date' => $next_week,
            'pc_username' => $pc_username,
            'pc_category' => $category,
            'pc_topic' => $topic)
        );

        $prev_year = date('Ymd', mktime(0, 0, 0, 1, 1, $the_year - 1));
        $next_year = date('Ymd', mktime(0, 0, 0, 1, 1, $the_year + 1));
        $pc_prev_year = pnModURL(
            __POSTCALENDAR__,
            'user',
            'view',
            array('viewtype' => 'year',
            'Date' => $prev_year,
            'pc_username' => $pc_username,
            'pc_category' => $category,
            'pc_topic' => $topic)
        );
        $pc_next_year = pnModURL(
            __POSTCALENDAR__,
            'user',
            'view',
            array('viewtype' => 'year',
            'Date' => $next_year,
            'pc_username' => $pc_username,
            'pc_category' => $category,
            'pc_topic' => $topic)
        );

        //=================================================================
        //  Populate the template
        //=================================================================
        $all_categories = pnModAPIFunc(__POSTCALENDAR__, 'user', 'getCategories');

        if (isset($calendarView)) {
            $tpl->assign_by_ref('CAL_FORMAT', $calendarView);
        }

        if ($viewtype == "week") {
            $last_blocks = array();
            foreach ($eventsByDate as $cdate => $day) {
                if (!empty($day['blocks'])) {
                    $tblock = array_reverse($day['blocks']);
                    $last_blocks[$cdate] = count($tblock) - 1;
                    for ($i = 0; $i < count($tblock); $i++) {
                        if (!empty($tblock[$i])) {
                            $last_blocks[$cdate] = count($tblock) - $i;
                            break;
                        }
                    }
                }
            }

            $tpl->assign("last_blocks", $last_blocks);

            // ── Pre-compute event overlap positions ─────────────────────────────────
            // The week template used to run an O(n_providers × n_days × n_timeslots × n_events)
            // nested loop to find overlapping events and compute their CSS width/left.
            // We compute that once here in PHP and pass the result to the template so the
            // template only needs a single array lookup per event.
            //
            // Structure: $event_positions[$providerid][$date][$eid] = ['width'=>%,'left'=>%]
            $_cal_iv       = (int)$GLOBALS['calendar_interval'];
            $_calSMin      = ($times[0]['hour'] * 60) + $times[0]['minute'];
            $_calEMin      = ($times[count($times) - 1]['hour'] * 60) + $times[count($times) - 1]['minute'];
            $_allDayStart  = sprintf('%02d:%02d:00', $times[0]['hour'], $times[0]['minute']);
            $_allDayDur    = ($_calEMin - $_calSMin) * 60; // seconds

            $event_positions = [];
            foreach ($provinfo as $_prov) {
                $_pid = (int)$_prov['id'];
                foreach ($eventsByDate as $_date => $_day_events) {
                    // Build a compact list of this provider's visible (non-IN/OUT) events
                    $_pday = [];
                    foreach ($_day_events as $_ev) {
                        if (empty($_ev['eid'])) { continue; }
                        $_cid = (int)($_ev['catid'] ?? 0);
                        if ($_cid === 2 || $_cid === 3) { continue; } // IN / OUT – not positioned
                        if (!empty($_ev['aid']) && $_pid !== (int)$_ev['aid']) { continue; }
                        $_st  = ($_ev['alldayevent'] == 1) ? $_allDayStart : $_ev['startTime'];
                        $_dur = ($_ev['alldayevent'] == 1) ? $_allDayDur   : (int)$_ev['duration'];
                        $_sh  = (int)substr($_st, 0, 2);
                        $_sm  = (int)substr($_st, 3, 2);
                        $_pday[] = [
                            'eid'   => $_ev['eid'],
                            'start' => $_sh * 60 + $_sm,
                            'end'   => $_sh * 60 + $_sm + $_dur / 60,
                        ];
                    }
                    if (empty($_pday)) { continue; }

                    // Sweep time slots — same three-way overlap logic as the template had
                    foreach ($times as $_slot) {
                        $_ss = $_slot['hour'] * 60 + $_slot['minute'];
                        $_se = $_ss + $_cal_iv;
                        $_in = [];
                        foreach ($_pday as $_pe) {
                            if (   ($_pe['start'] >= $_ss && $_pe['start'] < $_se)
                                || ($_pe['end']   > $_ss  && $_pe['end']  <= $_se)
                                || ($_pe['start'] < $_ss  && $_pe['end']  > $_se)) {
                                $_in[] = $_pe['eid'];
                            }
                        }
                        if (!empty($_in)) {
                            $_w = 100.0 / count($_in);
                            $_l = 0.0;
                            foreach ($_in as $_eid) {
                                if (!isset($event_positions[$_pid][$_date][$_eid])) {
                                    $event_positions[$_pid][$_date][$_eid] = ['width' => $_w, 'left' => $_l];
                                } else {
                                    if ($event_positions[$_pid][$_date][$_eid]['width'] > $_w) {
                                        $event_positions[$_pid][$_date][$_eid]['width'] = $_w;
                                    }
                                    if ($event_positions[$_pid][$_date][$_eid]['left'] < $_l) {
                                        $event_positions[$_pid][$_date][$_eid]['left'] = $_l;
                                    }
                                }
                                $_l += $_w;
                            }
                        }
                    }
                }
            }
            $tpl->assign('EVENT_POSITIONS', $event_positions);
            // ── /Pre-compute overlap positions ──────────────────────────────────────

            // ── Pre-warm xl() translation cache for strings used inside the event loop ──
            // xl() now has a static per-request cache, but calling it here ensures the
            // DB lookup happens once in PHP (measured in fetch time) rather than hundreds
            // of times inside Smarty (measured as render time).
            // Strings that appear per-event: double click to edit, Age, DOB, Click to view,
            // Synced, Counselors, IN/OUT/VACATION/LUNCH/RESERVED, New Appointment.
            // Day-name / month-name strings are also repeated 10× (once per provider).
            foreach ([
                'double click to edit', 'Age', 'DOB', 'Click to view', 'Synced',
                'Counselors', 'IN', 'OUT', 'VACATION', 'LUNCH', 'RESERVED',
                'New Appointment', 'Go to week of', 'All Users', 'All Facilities',
                'Providers', 'Today',
                'January','February','March','April','May','June',
                'July','August','September','October','November','December',
                'Sun','Mon','Tue','Wed','Thu','Fri','Sat',
                'Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday',
            ] as $_s) {
                xl($_s); // result ignored — side-effect is populating the static cache
            }
            // ── /Pre-warm cache ──────────────────────────────────────────────────────
        }

        $tpl->assign('STYLE', $GLOBALS['style']);
        $tpl->assign('show_days', $show_days);

        //$provinfo[count($provinfo) +1] = array("id" => "","lname" => "Other");
        $tpl->assign_by_ref('providers', $provinfo);

        if (pnVarCleanFromInput("show_days") != 1) {
            $tpl->assign('showdaysurl', "index.php?" . $_SERVER['QUERY_STRING'] . "&show_days=1");
        }

        // we fire off events to grab any additional module scripts or css files that desire to adjust the calendar
        $scriptFilterEvent = new ScriptFilterEvent('pnuserapi.php');
        $scriptFilterEvent->setContextArgument('viewtype', $viewtype);
        $calendarScripts = $GLOBALS['kernel']->getEventDispatcher()->dispatch($scriptFilterEvent, ScriptFilterEvent::EVENT_NAME);

        $styleFilterEvent = new StyleFilterEvent('pnuserapi.php');
        $styleFilterEvent->setContextArgument('viewtype', $viewtype);
        $calendarStyles = $GLOBALS['kernel']->getEventDispatcher()->dispatch($styleFilterEvent, StyleFilterEvent::EVENT_NAME);

        $tpl->assign('HEADER_SCRIPTS', $calendarScripts->getScripts());
        $tpl->assign('HEADER_STYLES', $calendarStyles->getStyles());
        $tpl->assign('interval', $GLOBALS['calendar_interval']);
        $tpl->assign_by_ref('VIEW_TYPE', $viewtype);
        $tpl->assign_by_ref('A_MONTH_NAMES', $pc_month_names);
        $tpl->assign_by_ref('A_LONG_DAY_NAMES', $pc_long_day_names);
        $tpl->assign_by_ref('A_SHORT_DAY_NAMES', $pc_short_day_names);
        $tpl->assign_by_ref('S_LONG_DAY_NAMES', $daynames);
        $tpl->assign_by_ref('S_SHORT_DAY_NAMES', $sdaynames);
        $tpl->assign_by_ref('A_EVENTS', $eventsByDate);
        $tpl->assign_by_ref('A_CATEGORY', $all_categories);
        $tpl->assign_by_ref('PREV_MONTH_URL', $pc_prev);
        $tpl->assign_by_ref('NEXT_MONTH_URL', $pc_next);
        $tpl->assign_by_ref('PREV_DAY_URL', $pc_prev_day);
        $tpl->assign_by_ref('NEXT_DAY_URL', $pc_next_day);
        $tpl->assign_by_ref('PREV_WEEK_URL', $pc_prev_week);
        $tpl->assign_by_ref('NEXT_WEEK_URL', $pc_next_week);
        $tpl->assign_by_ref('PREV_YEAR_URL', $pc_prev_year);
        $tpl->assign_by_ref('NEXT_YEAR_URL', $pc_next_year);
        $tpl->assign_by_ref('WEEK_START_DATE', $week_view_start);
        $tpl->assign_by_ref('WEEK_END_DATE', $week_view_end);
        $tpl->assign_by_ref('MONTH_START_DATE', $month_view_start);
        $tpl->assign_by_ref('MONTH_END_DATE', $month_view_end);
        $tpl->assign_by_ref('TODAY_DATE', $today_date);
        $tpl->assign_by_ref('DATE', $Date);
        $tpl->assign('SCHEDULE_BASE_URL', pnModURL(__POSTCALENDAR__, 'user', 'submit'));
        $tpl->assign_by_ref('intervals', $intervals);
    };

    //=================================================================
    //  Parse the template
    //=================================================================
    $template = "$template_name/views/$viewtype/$template_view_load.html";
    if (!$print) {
            $output .= "\n\n<!-- START POSTCALENDAR OUTPUT [-: HTTP://POSTCALENDAR.TV :-] -->\n\n";
            $_cal_t_render = microtime(true);                                                  // ← DIAG
            $output .= $tpl->fetch($template, $cacheid);    // cache id
            $GLOBALS['_cal_diag']['render_ms'] = round((microtime(true) - $_cal_t_render) * 1000, 2); // ← DIAG
            $GLOBALS['_cal_diag']['total_ms']  = round((microtime(true) - $GLOBALS['_cal_diag']['total_start']) * 1000, 2); // ← DIAG
            $output .= "\n\n<!-- END POSTCALENDAR OUTPUT [-: HTTP://POSTCALENDAR.TV :-] -->\n\n";
            $output .= _cal_diag_popup_html();                                                 // ← DIAG popup
    } else {
            echo "<html><head>";
            echo "</head><body>\n";
            echo $output;
            $tpl->display($template, $cacheid);
            echo postcalendar_footer();
            echo "\n</body></html>";
            exit;
    }

    //=================================================================
    //  Return the output
    //=================================================================
    return $output;
}

/**
 *  postcalendar_userapi_pcQueryEventsFA
 *  Returns an array containing the event's information for first available queiries
 *  @params array(key=>value)
 *  @params string key eventstatus
 *  @params int value -1 == hidden ; 0 == queued ; 1 == approved
 *  @return array $events[][]
 */
function &postcalendar_userapi_pcQueryEventsFA($args)
{

    $end = '0000-00-00';
    extract($args);
    $eventstatus = 1;
    if (is_numeric($event_status)) {
        $eventstatus = $event_status;
    }

    if (!isset($start)) {
        $start = Date_Calc::dateNow('%Y-%m-%d');
    }

    list($sy,$sm,$sd) = explode('-', $start);

    list($dbconn) = pnDBGetConn();
    $pntable = pnDBGetTables();
  // link to the events tables
    $table      =  $pntable['postcalendar_events'];
    $cattable   =  $pntable['postcalendar_categories'];

    $sql = "SELECT DISTINCT a.pc_eid,  a.pc_informant, a.pc_catid, a.pc_title, " .
    "a.pc_time, a.pc_hometext, a.pc_eventDate, a.pc_duration, a.pc_endDate, " .
    "a.pc_startTime, a.pc_recurrtype, a.pc_recurrfreq, a.pc_recurrspec, " .
    "a.pc_topic, a.pc_alldayevent, a.pc_location, a.pc_conttel, " .
    "a.pc_contname, a.pc_contemail, a.pc_website, a.pc_fee, a.pc_sharing, " .
    "a.pc_prefcatid, " .
    "b.pc_catcolor, b.pc_catname, b.pc_catdesc, a.pc_pid, a.pc_aid, a.synced, " .
    "concat(u.fname,' ',u.lname) as provider_name, " .
    "concat(pd.fname,' ',pd.lname) as patient_name, " .
    "concat(u2.fname, ' ', u2.lname) as owner_name, pd.DOB as patient_dob, " .
    "a.pc_facility" .
    "FROM  $table AS a " .
    "LEFT JOIN $cattable AS b ON b.pc_catid = a.pc_catid " .
    "LEFT JOIN users as u ON a.pc_aid = u.id " .
    "LEFT JOIN users as u2 ON a.pc_aid = u2.id " .
    "LEFT JOIN patient_data as pd ON a.pc_pid=pd.pid " .
    "WHERE a.pc_eventstatus = '" . pnVarPrepForStore($eventstatus) . "' " .
    "AND (a.pc_endDate >= '" . pnVarPrepForStore($start) . "' OR a.pc_endDate = '0000-00-00') " .
    "AND a.pc_eventDate <= '" . pnVarPrepForStore($end) . "' " .
    "AND (a.pc_aid = '" . pnVarPrepForStore($provider_id) . "' OR a.pc_aid = '')";

  //======================================================================
  //  START SEARCH FUNCTIONALITY
  //======================================================================
    if (!empty($s_keywords)) {
        $sql .= "AND ($s_keywords) ";
    }

    if (!empty($s_category)) {
        $sql .= "AND ($s_category) ";
    }

    if (!empty($s_topic)) {
        $sql .= "AND ($s_topic) ";
    }

    if (!empty($collide_etime) && !empty($collide_stime)) {
        $sql .= "AND NOT ((pc_endTime <= '" . pnVarPrepForStore($collide_stime) . "') OR (pc_startTime >= '" . pnVarPrepForStore($collide_etime) . "')) AND pc_endTime IS NOT NULL ";
    }

    if (!empty($category)) {
        $sql .= "AND (a.pc_catid = '" . pnVarPrepForStore($category) . "') ";
    }

    if (!empty($topic)) {
        $sql .= "AND (a.pc_topic = '" . pnVarPrepForStore($topic) . "') ";
    }

  //======================================================================
  //  Search sort and limitation
  //======================================================================
    if (empty($sort)) {
        $sql .= "GROUP BY a.pc_eid ORDER BY a.pc_startTime ASC";
    } else {
        $sql .= "GROUP BY a.pc_eid ORDER BY a.$sort";
    }

  //======================================================================
  //  END SEARCH FUNCTIONALITY
  //======================================================================
  //echo "<Br />sql: $sql<br />";
    $result = $dbconn->Execute($sql);
    if ($dbconn->ErrorNo() != 0) {
        die(text($dbconn->ErrorMsg()));
    }

  // put the information into an array for easy access
    $events = array();
  // return an empty array if we don't have any results
    if (!isset($result)) {
        return $events;
    }

    for ($i = 0; !$result->EOF; $result->MoveNext()) {
        // get the results from the query
        if (isset($tmp)) {
            unset($tmp);
        } $tmp = array();
        list($tmp['eid'],          $tmp['uname'],         $tmp['catid'],
         $tmp['title'],        $tmp['time'],          $tmp['hometext'],
         $tmp['eventDate'],    $tmp['duration'],      $tmp['endDate'],
         $tmp['startTime'],    $tmp['recurrtype'],    $tmp['recurrfreq'],
         $tmp['recurrspec'],   $tmp['topic'],         $tmp['alldayevent'],
         $tmp['location'],     $tmp['conttel'],       $tmp['contname'],
         $tmp['contemail'],    $tmp['website'],       $tmp['fee'],
         $tmp['sharing'],      $tmp['prefcatid'],     $tmp['catcolor'],
         $tmp['catname'],      $tmp['catdesc'],       $tmp['pid'],
         $tmp['aid'],          $tmp['provider_name'], $tmp['patient_name'],
         $tmp['owner_name'],   $tmp['patient_dob'],   $tmp['facility'])   = $result->fields;

        // grab the name of the topic
        $topicname = pcGetTopicName($tmp['topic']);
        // get the user id of event's author
        $cuserid = @$nuke_users[strtolower($tmp['uname'])];
        // check the current event's permissions
        // the user does not have permission to view this event
        // if any of the following evaluate as false
        if ($tmp['sharing'] == SHARING_PRIVATE && $cuserid != $userid) {
              continue;
        }

        // add event to the array if we passed the permissions check
        // this is the common information
        $events[$i]['eid']         = $tmp['eid'];
        $events[$i]['uname']       = $tmp['uname'];
        $events[$i]['uid']         = $cuserid;
        $events[$i]['catid']       = $tmp['catid'];
        $events[$i]['time']        = $tmp['time'];
        $events[$i]['eventDate']   = $tmp['eventDate'];
        $events[$i]['duration']    = $tmp['duration'];
        // there has to be a more intelligent way to do this

        @list($events[$i]['duration_hours'],$dmin) = @explode('.', ($tmp['duration'] / 60 / 60));
        $events[$i]['duration_minutes'] = substr(sprintf('%.2f', '.' . 60 * ($dmin / 100)), 2, 2);
        //''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''''
        $events[$i]['endDate']     = $tmp['endDate'];
        $events[$i]['startTime']   = $tmp['startTime'];
        $events[$i]['recurrtype']  = $tmp['recurrtype'];
        $events[$i]['recurrfreq']  = $tmp['recurrfreq'];
        $events[$i]['recurrspec']  = $tmp['recurrspec'];

        $rspecs = unserialize($tmp['recurrspec'], ['allowed_classes' => false]);
        $events[$i]['event_repeat_freq'] = $rspecs['event_repeat_freq'];
        $events[$i]['event_repeat_freq_type'] = $rspecs['event_repeat_freq_type'];
        $events[$i]['event_repeat_on_num'] = $rspecs['event_repeat_on_num'];
        $events[$i]['event_repeat_on_day'] = $rspecs['event_repeat_on_day'];
        $events[$i]['event_repeat_on_freq'] = $rspecs['event_repeat_on_freq'];

        $events[$i]['topic']       = $tmp['topic'];
        $events[$i]['alldayevent'] = $tmp['alldayevent'];
        $events[$i]['catcolor']    = $tmp['catcolor'];
        $events[$i]['catname']     = $tmp['catname'];
        $events[$i]['catdesc']     = $tmp['catdesc'];
        $events[$i]['pid']         = $tmp['pid'];
        $events[$i]['patient_name'] = $tmp['patient_name'];
        $events[$i]['provider_name'] = $tmp['provider_name'];
        $events[$i]['owner_name']  = $tmp['owner_name'];
        $events[$i]['patient_dob'] = $tmp['patient_dob'];
        $events[$i]['patient_age'] = date("Y") - substr(($tmp['patient_dob']), 0, 4);
        $events[$i]['facility']    = getfacility($tmp['facility']);
        $events[$i]['sharing']     = $tmp['sharing'];
        $events[$i]['prefcatid']   = $tmp['prefcatid'];
        $events[$i]['aid']         = $tmp['aid'];
        $events[$i]['intervals']   = ceil(($tmp['duration'] / 60) / $GLOBALS['calendar_interval']);
        if ($events[$i]['intervals'] == 0) {
            $events[$i]['intervals'] = 1;
        }

        // is this a public event to be shown as busy?
        if ($tmp['sharing'] == SHARING_BUSY && $cuserid != $userid) {
              // make it not display any information
              $events[$i]['title']       = _USER_BUSY_TITLE;
              $events[$i]['hometext']    = _USER_BUSY_MESSAGE;
              $events[$i]['desc']        = _USER_BUSY_MESSAGE;
              $events[$i]['conttel']     = '';
              $events[$i]['contname']    = '';
              $events[$i]['contemail']   = '';
              $events[$i]['website']     = '';
              $events[$i]['fee']         = '';
              $events[$i]['location']    = '';
              $events[$i]['street1']     = '';
              $events[$i]['street2']     = '';
              $events[$i]['city']        = '';
              $events[$i]['state']       = '';
              $events[$i]['postal']      = '';
        } else {
              $display_type = substr($tmp['hometext'], 0, 6);
            if ($display_type == ':text:') {
                $prepFunction = 'pcVarPrepForDisplay';
                $tmp['hometext'] = substr($tmp['hometext'], 6);
            } elseif ($display_type == ':html:') {
                $prepFunction = 'pcVarPrepHTMLDisplay';
                $tmp['hometext'] = substr($tmp['hometext'], 6);
            } else {
                $prepFunction = 'pcVarPrepHTMLDisplay';
            }

                unset($display_type);
                $events[$i]['title']       = $prepFunction($tmp['title']);
                $events[$i]['hometext']    = $prepFunction($tmp['hometext']);
                $events[$i]['desc']        = $events[$i]['hometext'];
                $events[$i]['conttel']     = $prepFunction($tmp['conttel']);
                $events[$i]['contname']    = $prepFunction($tmp['contname']);
                $events[$i]['contemail']   = $prepFunction($tmp['contemail']);
                $events[$i]['website']     = $prepFunction(postcalendar_makeValidURL($tmp['website']));
                $events[$i]['fee']         = $prepFunction($tmp['fee']);
                $loc = unserialize($tmp['location'], ['allowed_classes' => false]);
                $events[$i]['location']   = $prepFunction($loc['event_location']);
                $events[$i]['street1']    = $prepFunction($loc['event_street1']);
                $events[$i]['street2']    = $prepFunction($loc['event_street2']);
                $events[$i]['city']       = $prepFunction($loc['event_city']);
                $events[$i]['state']      = $prepFunction($loc['event_state']);
                $events[$i]['postal']     = $prepFunction($loc['event_postal']);
        }

        $i++;
    }

    unset($tmp);
    $result->Close();
    return $events;
}


/**
 *  postcalendar_userapi_pcQueryEvents
 *  INPUT
 *  $args = Array of values possibly containing:
 *     $provider_id = array of provider ID numbers
 *
 *  Returns an array containing the event's information
 *  @params array(key=>value)
 *  @params string key eventstatus
 *  @params int value -1 == hidden ; 0 == queued ; 1 == approved
 *  @return array $events[][]
 */
function &postcalendar_userapi_pcQueryEvents($args)
{
    $end = '0000-00-00';
    extract($args);

  // echo "<!-- args = "; print_r($args); echo " -->\n"; // debugging

  // $pc_username = pnVarCleanFromInput('pc_username');
    $pc_username = $_SESSION['pc_username'] ?? ''; // from Michael Brinson 2006-09-19
    if (empty($pc_username) || is_array($pc_username)) {
        $pc_username = "__PC_ALL__";
    }

  //echo "DEBUG pc_username: $pc_username \n"; // debugging

    $topic = pnVarCleanFromInput('pc_topic');
    $category = pnVarCleanFromInput('pc_category');
    if (!empty($pc_username) && (strtolower($pc_username) != 'anonymous')) {
        if ($pc_username == '__PC_ALL__' || $pc_username == -1) {
            $ruserid = -1;
        } else {
            $user = (new UserService())->getIdByUsername($pc_username);
            if ($user) {
                $ruserid = $user;
            } else {
                $ruserid = -1;
            }
        }
    }

    if (!isset($eventstatus)) {
        $eventstatus = 1;
    }

  // sanity check on eventstatus
    if ((int)$eventstatus < -1 || (int)$eventstatus > 1) {
        $eventstatus = 1;
    }

    if (!isset($start)) {
        $start = Date_Calc::dateNow('%Y-%m-%d');
    }

    list($sy,$sm,$sd) = explode('-', $start);

    list($dbconn) = pnDBGetConn();
    $pntable = pnDBGetTables();
  // link to the events tables
    $table      =  $pntable['postcalendar_events'];
    $cattable   =  $pntable['postcalendar_categories'];

    $sql = "SELECT DISTINCT a.pc_eid,  a.pc_informant, a.pc_catid, " .
    "a.pc_title, a.pc_time, a.pc_hometext, a.pc_eventDate, a.pc_duration, " .
    "a.pc_endDate, a.pc_startTime, a.pc_recurrtype, a.pc_recurrfreq, " .
    "a.pc_recurrspec, a.pc_topic, a.pc_alldayevent, a.pc_location, " .
    "a.pc_conttel, a.pc_contname, a.pc_contemail, a.pc_website, a.pc_fee, " .
    "a.pc_sharing, a.pc_prefcatid, b.pc_catcolor, b.pc_catname, " .
    "b.pc_catdesc, a.pc_pid, a.pc_apptstatus, a.pc_aid, a.synced, " .
    "concat(u.fname,' ',u.lname) as provider_name, " .
    "concat(pd.lname,', ',pd.fname) as patient_name, " .
    "concat(u2.fname, ' ', u2.lname) as owner_name, " .
    "DOB as patient_dob, a.pc_facility, pd.pubpid, a.pc_gid, " .
    "tg.group_name, tg.group_type, tg.group_status, " .
    "fac.name as facility_name, fac.color as facility_color, b.pc_cattype " .
    "FROM $table AS a " .
    "LEFT JOIN $cattable AS b ON b.pc_catid = a.pc_catid " .
    "LEFT JOIN users as u ON a.pc_aid = u.id " .
    "LEFT JOIN users as u2 ON a.pc_aid = u2.id " .
    "LEFT JOIN patient_data as pd ON a.pc_pid = pd.pid " .
    "LEFT JOIN therapy_groups as tg ON a.pc_gid = tg.group_id " .
    "LEFT JOIN facility AS fac ON a.pc_facility = fac.id " .
    "WHERE  a.pc_eventstatus = '" . pnVarPrepForStore($eventstatus) . "' " .
    "AND ((a.pc_endDate >= '" . pnVarPrepForStore($start) . "' AND a.pc_eventDate <= '" . pnVarPrepForStore($end) . "') OR " .
    "(a.pc_endDate = '0000-00-00' AND a.pc_eventDate >= '" . pnVarPrepForStore($start) . "' AND " .
    "a.pc_eventDate <= '" . pnVarPrepForStore($end) . "')) ";

    // Custom filtering
    $calFilterEvent = new CalendarFilterEvent();
    $calFilterEvent = $GLOBALS["kernel"]->getEventDispatcher()->dispatch(CalendarFilterEvent::EVENT_HANDLE, $calFilterEvent, 10);
    $calFilter = $calFilterEvent->getCustomWhereFilter();
    $sql .= " AND $calFilter ";

  //==================================
  //FACILITY FILTERING (lemonsoftware)(CHEMED)
    if ($_SESSION['pc_facility']) {
            $pc_facility = $_SESSION['pc_facility'];
            $sql .= " AND a.pc_facility = '" . pnVarPrepForStore($pc_facility) . "' "; /*
                      AND u.facility_id = $pc_facility
                      AND u2.facility_id = $pc_facility "; */
    } elseif (!empty($pc_facility)) {
        // pc_facility could be provided in the search arguments -- JRM March 2008
        $sql .= " AND a.pc_facility = '" . pnVarPrepForStore($pc_facility) . "' "; /*.
                " AND u.facility_id = $pc_facility".
                " AND u2.facility_id = $pc_facility "; */
    }

  //EOS FACILITY FILTERING (lemonsoftware)
  //==================================


  // The above 3 lines replaced these:
  //   AND (a.pc_endDate >= '$start' OR a.pc_endDate = '0000-00-00')
  //   AND a.pc_eventDate <= '$end' ";

    if (!empty($providerID)) {
        $ruserid = $providerID;
    }

  // eliminate ruserid if we're trying to query by provider_id -- JRM
    if (!empty($provider_id)) {
        unset($ruserid);
    }

    if (isset($ruserid)) {
        // get all events for the specified username
        if ($ruserid == -1) {
            $sql .= "AND (a.pc_sharing = '" . pnVarPrepForStore(SHARING_BUSY) . "' ";
            $sql .= "OR a.pc_sharing = '" . pnVarPrepForStore(SHARING_PUBLIC) . "') ";
        } else {
            $sql .= "AND a.pc_aid IN (0, " . pnVarPrepForStore($ruserid) . ") ";
        }
    } elseif (!empty($provider_id)) {
        // get all events for a variety of provider IDs -- JRM
        if ($provider_id[0] != "_ALL_") {
            /**add all the events from the clinic provider id = 0*/
            $provider_id_esc = [];
            foreach ($provider_id as $prov_id) {
                $provider_id_esc[] = "'" . pnVarPrepForStore($prov_id) . "'";
            }
            $sql .= "AND a.pc_aid in (0," . implode(",", $provider_id_esc) . ") ";
        }
    } else {
        // get all events for logged in user plus global events
        $sql .= "AND (a.pc_aid IN (0," . pnVarPrepForStore($_SESSION['authUserID']) . ") OR a.pc_sharing = '" . pnVarPrepForStore(SHARING_GLOBAL) . "') ";
    }

  //======================================================================
  //  START SEARCH FUNCTIONALITY
  //======================================================================
    if (!empty($s_keywords)) {
        $sql .= "AND ($s_keywords) ";
    }

    if (!empty($s_category)) {
        $sql .= "AND ($s_category) ";
    }

    if (!empty($s_topic)) {
        $sql .= "AND ($s_topic) ";
    }

    if (!empty($category)) {
        $sql .= "AND (a.pc_catid = '" . pnVarPrepForStore($category) . "') ";
    }

    if (!empty($topic)) {
        $sql .= "AND (a.pc_topic = '" . pnVarPrepForStore($topic) . "') ";
    }

  //======================================================================
  //  Search sort and limitation
  //======================================================================
    if (empty($sort)) {
        $sql .= "GROUP BY a.pc_eid ORDER BY a.pc_time DESC";
    } else {
        $sql .= "GROUP BY a.pc_eid ORDER BY a.$sort";
    }

  //======================================================================
  //  END SEARCH FUNCTIONALITY
  //======================================================================
  //echo "<br />sq: $sql<br />";

  // echo "<!-- " . $sql . " -->\n"; // debugging

    $_cal_t_q = microtime(true);                                                    // ← DIAG
    $result = $dbconn->Execute($sql);
    $GLOBALS['_cal_diag']['query_ms'] = round((microtime(true) - $_cal_t_q) * 1000, 2); // ← DIAG
    if ($dbconn->ErrorNo() != 0) {
        die(text($dbconn->ErrorMsg()));
    }

  // put the information into an array for easy access
    $events = array();
  // return an empty array if we don't have any results
    if (!isset($result)) {
        return $events;
    }

    // ── Pre-build category-name translation cache ──────────────────────────────
    // xl_appt_category() delegates to xl() which runs a SQL query every call.
    // There are only ~15 unique categories, so we translate them all once here
    // and do a hash lookup per row instead of firing a SQL query per row.
    $_cat_name_cache = [];
    $_cat_res = sqlStatement(
        "SELECT pc_catid, pc_catname FROM openemr_postcalendar_categories"
    );
    while ($_cat_row = sqlFetchArray($_cat_res)) {
        $_cat_name_cache[(int)$_cat_row['pc_catid']] = xl_appt_category($_cat_row['pc_catname']);
    }
    // ── /Pre-build cache ────────────────────────────────────────────────────

    $_cal_t_fetch_loop   = microtime(true);  // ← DIAG: row-loop start
    $_diag_t_age         = 0.0;  // ← DIAG: cumulative getPatientAge time
    $_diag_t_facility    = 0.0;  // ← DIAG: cumulative getFacility time
    $_diag_t_unserialize = 0.0;  // ← DIAG: cumulative unserialize time
    $_diag_t_list        = 0.0;  // ← DIAG: list() unpack + ADOdb fields access
    $_diag_t_prep        = 0.0;  // ← DIAG: pcVarPrep* string sanitization calls
    $_diag_t_assigns     = 0.0;  // ← DIAG: plain field assignment block
    for ($i = 0; !$result->EOF; $result->MoveNext()) {

        // ── DIAG: time list() unpack + ADOdb fields access + permission check ──
        $_t_s = microtime(true);
        if (isset($tmp)) { unset($tmp); } $tmp = array();
        list($tmp['eid'],          $tmp['uname'],       $tmp['catid'],
         $tmp['title'],        $tmp['time'],        $tmp['hometext'],
         $tmp['eventDate'],    $tmp['duration'],    $tmp['endDate'],
         $tmp['startTime'],    $tmp['recurrtype'],  $tmp['recurrfreq'],
         $tmp['recurrspec'],   $tmp['topic'],       $tmp['alldayevent'],
         $tmp['location'],     $tmp['conttel'],     $tmp['contname'],
         $tmp['contemail'],    $tmp['website'],     $tmp['fee'],
         $tmp['sharing'],      $tmp['prefcatid'],   $tmp['catcolor'],
         $tmp['catname'],      $tmp['catdesc'],     $tmp['pid'],
         $tmp['apptstatus'],   $tmp['aid'],         $tmp['synced'],
         $tmp['provider_name'],
         $tmp['patient_name'], $tmp['owner_name'],  $tmp['patient_dob'],
         $tmp['facility'],     $tmp['pubpid'],      $tmp['gid'],
         $tmp['group_name'],   $tmp['group_type'],  $tmp['group_status'],
         $tmp['facility_name'], $tmp['facility_color'], $tmp['cattype']) = $result->fields;
        if (!empty($nuke_users)) {
            $cuserid = @$nuke_users[strtolower($tmp['uname'])];
        } else {
            $cuserid = '';
        }
        if ($tmp['sharing'] == SHARING_PRIVATE && $cuserid != $userid) {
            $_diag_t_list += microtime(true) - $_t_s;
            continue;
        }
        $_diag_t_list += microtime(true) - $_t_s;
        // ── /DIAG ──

        // ── DIAG: time plain field assignments ──
        $_t_s = microtime(true);
        // Only fields actually read by the week/day/month templates are assigned.
        // ~16 dead fields (uname, uid, time, duration_h/m, recurrfreq, recurrspec,
        // topic, catdesc, pubpid, provider_name, owner_name, sharing, prefcatid,
        // topictext, intervals, desc) have been dropped.
        $events[$i]['eid']           = $tmp['eid'];
        $events[$i]['catid']         = $tmp['catid'];
        $events[$i]['cattype']       = (int)$tmp['cattype'];  // replaces per-event sqlQuery in templates
        $events[$i]['eventDate']     = $tmp['eventDate'];
        $events[$i]['duration']      = $tmp['duration'];
        $events[$i]['endDate']       = $tmp['endDate'];       // needed by far-future DIAG scan
        $events[$i]['startTime']     = $tmp['startTime'];
        $events[$i]['recurrtype']    = $tmp['recurrtype'];
        $events[$i]['alldayevent']   = $tmp['alldayevent'];
        $events[$i]['catcolor']      = $tmp['catcolor'];
        $events[$i]['catname']       = $_cat_name_cache[(int)$tmp['catid']] ?? xl_appt_category($tmp['catname']);
        $events[$i]['pid']           = $tmp['pid'];
        $events[$i]['apptstatus']    = $tmp['apptstatus'];
        $events[$i]['patient_name']  = $tmp['patient_name'];
        $events[$i]['patient_dob']   = $tmp['patient_dob'];
        $events[$i]['patient_age']   = empty($tmp['patient_dob'])
            ? '' : (int)date("Y") - (int)substr(str_replace('-', '', $tmp['patient_dob']), 0, 4);
        $events[$i]['facility']      = $tmp['facility'];
        $events[$i]['aid']           = $tmp['aid'];
        $events[$i]['synced']        = $tmp['synced'];
        $events[$i]['gid']           = $tmp['gid'];
        $events[$i]['group_name']    = $tmp['group_name'];
        $events[$i]['group_type']    = $tmp['group_type'];
        $events[$i]['group_status']  = $tmp['group_status'];
        $events[$i]['facility_name']  = $tmp['facility_name']  ?? '';
        $events[$i]['facility_color'] = $tmp['facility_color'] ?? '';
        $events[$i]['group_counselors'] = null; // filled by bulk fetch below
        $_diag_t_assigns += microtime(true) - $_t_s;
        // ── /DIAG ──

        // ── DIAG: time pcVarPrep sanitization (title + hometext only) ──
        $_t_s = microtime(true);
        if ($tmp['sharing'] == SHARING_BUSY && $cuserid != $userid) {
            // public busy block — show no personal information
            $events[$i]['title']    = _USER_BUSY_TITLE;
            $events[$i]['hometext'] = _USER_BUSY_MESSAGE;
        } else {
            // Strip the legacy :text:/:html: prefix if present
            $display_type = substr($tmp['hometext'], 0, 6);
            if ($display_type == ':text:' || $display_type == ':html:') {
                $tmp['hometext'] = substr($tmp['hometext'], 6);
            }
            unset($display_type);
            // htmlspecialchars() gives identical XSS protection to the old pcVarPrep chain
            // (script tags become &lt;script&gt;) without the 4-regex-per-field overhead.
            $events[$i]['title']    = htmlspecialchars($tmp['title'],    ENT_QUOTES, 'UTF-8');
            $events[$i]['hometext'] = htmlspecialchars($tmp['hometext'], ENT_QUOTES, 'UTF-8');
            // Legacy PostCalendar fields — never rendered in any OpenEMR calendar template
            $events[$i]['conttel']   = '';
            $events[$i]['contname']  = '';
            $events[$i]['contemail'] = '';
            $events[$i]['website']   = '';
            $events[$i]['fee']       = '';
            $events[$i]['location']  = '';
            $events[$i]['street1']   = '';
            $events[$i]['street2']   = '';
            $events[$i]['city']      = '';
            $events[$i]['state']     = '';
            $events[$i]['postal']    = '';
        }
        $_diag_t_prep += microtime(true) - $_t_s;
        // ── /DIAG ──

        $i++;
    }

    // ── Bulk-fetch group counselors (replaces N+1 getProvidersOfEvent calls) ──
    if (!empty($events)) {
        $all_eids = implode(',', array_map('intval', array_column($events, 'eid')));
        $bulk_res = sqlStatement(
            "SELECT pc_eid, pc_multiple, pc_aid FROM openemr_postcalendar_events WHERE pc_eid IN ($all_eids)"
        );
        $eid_multiple_map = [];
        $eid_aid_map      = [];
        $multiple_aid_map = [];
        while ($crow = sqlFetchArray($bulk_res)) {
            $ceid  = (int)$crow['pc_eid'];
            $cmult = (int)$crow['pc_multiple'];
            $eid_multiple_map[$ceid] = $cmult;
            if ($cmult > 0) {
                $multiple_aid_map[$cmult][] = $crow['pc_aid'];
            } else {
                $eid_aid_map[$ceid][] = $crow['pc_aid'];
            }
        }
        foreach ($events as &$ev) {
            $ceid  = (int)$ev['eid'];
            $cmult = $eid_multiple_map[$ceid] ?? 0;
            $ev['group_counselors'] = $cmult > 0
                ? ($multiple_aid_map[$cmult] ?? null)
                : ($eid_aid_map[$ceid]      ?? null);
        }
        unset($ev);
    }
    // ── /Bulk counselors ──

    // ── DIAG: record row count, fetch-loop time, and far-future recurring events ──
    $GLOBALS['_cal_diag']['row_count']            = $i;
    $GLOBALS['_cal_diag']['fetch_ms']             = round((microtime(true) - $_cal_t_fetch_loop) * 1000, 2);
    $GLOBALS['_cal_diag']['loop_age_ms']          = round($_diag_t_age * 1000, 2);
    $GLOBALS['_cal_diag']['loop_facility_ms']     = round($_diag_t_facility * 1000, 2);
    $GLOBALS['_cal_diag']['loop_unserialize_ms']  = round($_diag_t_unserialize * 1000, 2);
    $GLOBALS['_cal_diag']['loop_list_ms']         = round($_diag_t_list * 1000, 2);
    $GLOBALS['_cal_diag']['loop_prep_ms']         = round($_diag_t_prep * 1000, 2);
    $GLOBALS['_cal_diag']['loop_assigns_ms']      = round($_diag_t_assigns * 1000, 2);
    $_diag_cutoff = date('Y-m-d', strtotime('+2 years'));
    foreach ($events as $_diag_ev) {
        $_diag_rtype = (int)($_diag_ev['recurrtype'] ?? 0);
        if ($_diag_rtype > 0) {
            $_diag_end = $_diag_ev['endDate'] ?? '0000-00-00';
            if ($_diag_end === '0000-00-00' || $_diag_end > $_diag_cutoff) {
                $GLOBALS['_cal_diag']['far_future'][] = [
                    'eid'        => $_diag_ev['eid']       ?? 0,
                    'title'      => $_diag_ev['title']     ?? '',
                    'startDate'  => $_diag_ev['eventDate'] ?? '',
                    'endDate'    => $_diag_end,
                    'recurrtype' => $_diag_rtype,
                ];
            }
        }
    }
    // ── /DIAG ─────────────────────────────────────────────────────────────────

    unset($tmp);
    $result->Close();
    return $events;
}


function getBlockTime($time)
{

    if ($time == 0 || strlen($time) == 0) {
        return "all_day";
    }

    $ts = strtotime($time);
    $half = 0;
    $minutes = date("i", $ts);
    $hour = date("H", $ts);
    if ($minutes >= 30) {
        $half = 1;
    }

    $blocknum = (($hour * 2) + $half);
    return strval($blocknum);
}

/*==========================
 * Gather up all the Events matching the arguements
 * Arguements can be:
 *  start = starting date in m/d/Y format
 *  end = ending date in m/d/Y format
 *  viewtype = day|week|month|year
 *  provider_id = array of numeric IDs  <-- specified by JRM
 *========================== */
function &postcalendar_userapi_pcGetEvents($args)
{
    $s_keywords = $s_category = $s_topic = '';
    extract($args);

    $date = postcalendar_getDate();
    $cy = substr($date, 0, 4);
    $cm = substr($date, 4, 2);
    $cd = substr($date, 6, 2);
    if (isset($start) && isset($end)) {
        // parse start date
        list($sm,$sd,$sy) = explode('/', $start);
        // parse end date
        list($em,$ed,$ey) = explode('/', $end);

        $s = (int) "$sy$sm$sd";
        if ($s > $date) {
            $cy = $sy;
            $cm = $sm;
            $cd = $sd;
        }

        $start_date = Date_Calc::dateFormat($sd, $sm, $sy, '%Y-%m-%d');
        $end_date = Date_Calc::dateFormat($ed, $em, $ey, '%Y-%m-%d');
    } else {
        // missing start OR end date, set them to the current date
        $sm = $em = $cm;
        $sd = $ed = $cd;
        $sy = $cy;
        $ey = $cy + 2;
        $start_date = $sy . '-' . $sm . '-' . $sd;
        $end_date = $ey . '-' . $em . '-' . $ed;
    }

    if (!empty($faFlag) && !isset($events)) {
        $a = array('faFlag' => true,'start' => $start_date,'end' => $end_date,'s_keywords' => $s_keywords,'s_category' => $s_category,'s_topic' => $s_topic,'viewtype' => $viewtype, 'provider_id' => $provider_id, 'event_status' => $event_status);
        $events = pnModAPIFunc(__POSTCALENDAR__, 'user', '<strong></strong>pcQueryEventsFA', $a);
    } elseif (!empty($collideFlag) && !isset($events)) {
        $a = array('collideFlag' => true,'start' => $start_date,'end' => $end_date, 'provider_id' => $provider_id, 'collide_stime' => $stime, 'collide_etime' => $etime);
        $events = pnModAPIFunc(__POSTCALENDAR__, 'user', 'pcQueryEventsFA', $a);
    } elseif (!empty($listappsFlag) && !isset($events)) {
        $a = array('listappsFlag' => true,'start' => $start_date,'end' => $end_date, 'patient_id' => $patient_id, 's_keywords' => $s_keywords);
        $events = pnModAPIFunc(__POSTCALENDAR__, 'user', 'pcQueryEvents', $a);
    } elseif (!isset($events)) {
        if (!isset($s_keywords)) {
            $s_keywords = '';
        }

        $providerID = $providerID ?? '';

        $a = array('start' => $start_date,'end' => $end_date,'s_keywords' => $s_keywords,'s_category' => $s_category,'s_topic' => $s_topic,'viewtype' => ($viewtype ?? null), "sort" => "pc_startTime ASC, a.pc_duration ASC ",'providerID' => $providerID, 'provider_id' => $provider_id);
        $events = pnModAPIFunc(__POSTCALENDAR__, 'user', 'pcQueryEvents', $a);
    }

    //==============================================================
    //  Here we build an array consisting of the date ranges
    //  specific to the current view.  This array is then
    //  used to build the calendar display.
    //==============================================================
    $days = array();
    $sday = Date_Calc::dateToDays($sd, $sm, $sy);
    $eday = Date_Calc::dateToDays($ed, $em, $ey);
    for ($cday = $sday; $cday <= $eday; $cday++) {
        $d = Date_Calc::daysToDate($cday, '%d');
        $m = Date_Calc::daysToDate($cday, '%m');
        $y = Date_Calc::daysToDate($cday, '%Y');
        $store_date = Date_Calc::dateFormat($d, $m, $y, '%Y-%m-%d');
        $days[$store_date] = array();
    }

    $_cal_t_calc = microtime(true);                                                    // ← DIAG
    $days = calculateEvents($days, $events, ($viewtype ?? null));
    $GLOBALS['_cal_diag']['php_calc_ms'] = round((microtime(true) - $_cal_t_calc) * 1000, 2); // ← DIAG

    $event = new CalendarUserGetEventsFilter();
    $event->setEventsByDays($days);
    $event->setViewType($viewtype);
    $event->setKeywords($s_keywords);
    $event->setCategory($s_category);
    $event->setStartDate($start_date);
    $event->setEndDate($end_date);
    $event->setProviderID($providerID ?? $provider_id ?? null);

    $result = $GLOBALS['kernel']->getEventDispatcher()->dispatch($event, CalendarUserGetEventsFilter::EVENT_NAME);
    if ($result instanceof CalendarUserGetEventsFilter) {
        $days = $result->getEventsByDays();
    }
    return $days;
}

//===========================
// Given an array of events, an array of days, and a view type
// fill days with events (recurring is the challenge)
//===========================
function calculateEvents($days, $events, $viewtype)
{
  //
    $date = postcalendar_getDate();
    $cy = substr($date, 0, 4);
    $cm = substr($date, 4, 2);
    $cd = substr($date, 6, 2);

  // here the start_date value is set to whatever comes in
  // on postcalendar_getDate() which is not always the first
  // date of the days array -- JRM
    $start_date = "$cy-$cm-$cd";

  // here we've made the start_date equal to the first date
  // of the days array, makes sense, right? -- JRM
    $days_keys = array_keys($days);
    $start_date = $days_keys[0];
    $day_number = count($days_keys);

  // Optimization of the stop date to not be much later than required.
    $tmpsecs = strtotime($start_date);
    if ($viewtype == 'day') {
        $tmpsecs +=  3 * 24 * 3600;
    } elseif ($viewtype == 'week') {
        $tmpsecs +=  9 * 24 * 3600;
    } elseif ($viewtype == 'month') {
        if ($day_number > 35) {
            $tmpsecs = strtotime("+41 days", $tmpsecs); // Added for 6th row by epsdky 2017
        } else {
            $tmpsecs = strtotime("+34 days", $tmpsecs);
        }
    } else {
        $tmpsecs += 367 * 24 * 3600;
    }

    $last_date = date('Y-m-d', $tmpsecs);

    foreach ($events as $event) {
        // get the name of the topic
        $topicname = pcGetTopicName($event['topic']);

        $eventD = $event['eventDate'];
        $eventS = $event['startTime'];

        switch ($event['recurrtype']) {
            //==============================================================
            //  Events that do not repeat only have a startday
            //==============================================================
            case NO_REPEAT:
                if (isset($days[$event['eventDate']])) {
                    array_push($days[$event['eventDate']], $event);
                    if ($viewtype == "week") {
                        //echo "non repeating date eventdate: $eventD  startime:$eventS block #: " . getBlockTime($eventS) ."<br />";
                        fillBlocks($eventD, $days);
                        //echo "for $eventD loading " . getBlockTime($eventS) . "<br /><br />";
                        $gbt = getBlockTime($eventS);
                        $days[$eventD]['blocks'][$gbt][$eventD][] = $event;
                        //echo "event is: " . print_r($days[$eventD]['blocks'][$gbt],true) . " <br />";
                        //echo "begin printing blocks for $eventD<br />";
                        //print_r($days[$eventD]['blocks']);
                        //echo "end printing blocks<br />";
                    }
                }
                break;

            //==============================================================
            //  Find events that repeat at a certain frequency
            //  Every,Every Other,Every Third,Every Fourth
            //  Day,Week,Month,Year,MWF,TR,M-F,SS
            //==============================================================
            case REPEAT:
            case REPEAT_DAYS:
                // Stop date selection code modified and moved here by epsdky 2017 (details in commit)
                if ($last_date > $event['endDate']) {
                    $stop = $event['endDate'];
                } else {
                    $stop = $last_date;
                }

                list($esY,$esM,$esD) = explode('-', $event['eventDate']);
                $event_recurrspec = @unserialize($event['recurrspec'], ['allowed_classes' => false]);

                if (checkEvent($event['recurrtype'], $event_recurrspec)) {
                    break;
                }

                $rfreq = $event_recurrspec['event_repeat_freq'];
                $rtype = $event_recurrspec['event_repeat_freq_type'];
                $exdate = $event_recurrspec['exdate']; // this attribute follows the iCalendar spec http://www.ietf.org/rfc/rfc2445.txt

                // we should bring the event up to date to make this a tad bit faster
                // any ideas on how to do that, exactly??? dateToDays probably.
                $nm = $esM;
                $ny = $esY;
                $nd = $esD;
                $occurance = Date_Calc::dateFormat($nd, $nm, $ny, '%Y-%m-%d');
                while ($occurance < $start_date) {
                    $occurance =& __increment($nd, $nm, $ny, $rfreq, $rtype);
                    list($ny,$nm,$nd) = explode('-', $occurance);
                }

                while ($occurance <= $stop) {
                    if (isset($days[$occurance])) {
                        // check for date exceptions before pushing the event into the days array -- JRM
                        $excluded = false;
                        if (isset($exdate)) {
                            foreach (explode(",", $exdate) as $exception) {
                                // occurrance format == yyyy-mm-dd
                                // exception format == yyyymmdd
                                if (preg_replace("/-/", "", $occurance) == $exception) {
                                    $excluded = true;
                                }
                            }
                        }

                        // push event into the days array
                        if ($excluded == false) {
                            array_push($days[$occurance], $event);
                        }

                        if ($viewtype == "week") {
                            fillBlocks($occurance, $days);
                            //echo "for $occurance loading " . getBlockTime($eventS) . "<br /><br />";
                            $gbt = getBlockTime($eventS);
                            $days[$occurance]['blocks'][$gbt][$occurance][] = $event;
                            //echo "begin printing blocks for $eventD<br />";
                            //print_r($days[$occurance]['blocks']);
                            //echo "end printing blocks<br />";
                        }
                    }

                    $occurance =& __increment($nd, $nm, $ny, $rfreq, $rtype);
                    list($ny,$nm,$nd) = explode('-', $occurance);
                }
                break;

            //==============================================================
            //  Find events that repeat on certain parameters
            //  On 1st,2nd,3rd,4th,Last
            //  Sun,Mon,Tue,Wed,Thu,Fri,Sat
            //  Every N Months
            //==============================================================
            case REPEAT_ON:
                // Stop date selection code modified and moved here by epsdky 2017 (details in commit)
                if ($last_date > $event['endDate']) {
                    $stop = $event['endDate'];
                } else {
                    $stop = $last_date;
                }

                list($esY,$esM,$esD) = explode('-', $event['eventDate']);
                $event_recurrspec = @unserialize($event['recurrspec'], ['allowed_classes' => false]);

                if (checkEvent($event['recurrtype'], $event_recurrspec)) {
                    break;
                }

                $rfreq = $event_recurrspec['event_repeat_on_freq'];
                $rnum  = $event_recurrspec['event_repeat_on_num'];
                $rday  = $event_recurrspec['event_repeat_on_day'];
                $exdate = $event_recurrspec['exdate']; // this attribute follows the iCalendar spec http://www.ietf.org/rfc/rfc2445.txt

                //==============================================================
                //  Populate - Enter data into the event array
                //==============================================================
                $nm = $esM;
                $ny = $esY;
                $nd = $esD;

                if (isset($event_recurrspec['rt2_pf_flag']) && $event_recurrspec['rt2_pf_flag']) {
                    $nd = 1; // Added by epsdky 2016.
                }

                // $nd will sometimes be 29, 30 or 31 and if used in the mktime functions
                // below a problem with overfow will occur so it is set to 1 to prevent this.
                // (for rt2 appointments set prior to fix it remains unchanged). This can be done
                // since $nd has no influence past the mktime functions - epsdky 2016.

                // make us current
                while ($ny < $cy) {
                    $occurance = date('Y-m-d', mktime(0, 0, 0, $nm + $rfreq, $nd, $ny));
                    list($ny,$nm,$nd) = explode('-', $occurance);
                }

                // populate the event array
                while ($ny <= $cy) {
                    $dnum = $rnum; // get day event repeats on
                    do {
                        $occurance = Date_Calc::NWeekdayOfMonth($dnum--, $rday, $nm, $ny, $format = "%Y-%m-%d");
                    } while ($occurance === -1);

                    if (isset($days[$occurance]) && $occurance <= $stop) {
                        // check for date exceptions before pushing the event into the days array -- JRM
                        $excluded = false;
                        if (isset($exdate)) {
                            foreach (explode(",", $exdate) as $exception) {
                                // occurrance format == yyyy-mm-dd
                                // exception format == yyyymmdd
                                if (preg_replace("/-/", "", $occurance) == $exception) {
                                    $excluded = true;
                                }
                            }
                        }

                        // push event into the days array
                        if ($excluded == false) {
                            array_push($days[$occurance], $event);
                        }

                        if ($viewtype == "week") {
                            fillBlocks($occurance, $days);
                            //echo "for $occurance loading " . getBlockTime($eventS) . "<br /><br />";
                            $gbt = getBlockTime($eventS);
                            $days[$occurance]['blocks'][$gbt][$occurance][] = $event;
                        }
                    }

                    $occurance = date('Y-m-d', mktime(0, 0, 0, $nm + $rfreq, $nd, $ny));
                    list($ny,$nm,$nd) = explode('-', $occurance);
                }
                break;
        } // <- end of switch($event['recurrtype'])
    } // <- end of foreach($events as $event)
    return $days;
}

/**
 * _cal_diag_popup_html
 *
 * Builds the floating diagnostic panel injected into the live calendar page.
 * Reads timing + stats collected in $GLOBALS['_cal_diag'] during this request.
 * The popup is a fixed-position button (bottom-right); click to expand/collapse.
 *
 * @return string   HTML to append to the calendar output.
 */
function _cal_diag_popup_html(): string
{
    $d = $GLOBALS['_cal_diag'] ?? [];
    if (empty($d) || empty($d['total_start'])) {
        return '';
    }

    // ── colour helpers ────────────────────────────────────────────────────────
    $ms_color = function (float $ms): string {
        if ($ms < 100)  return '#27ae60';
        if ($ms < 500)  return '#e67e22';
        return '#e74c3c';
    };
    $row_color = function (int $n): string {
        if ($n < 500)  return '#27ae60';
        if ($n < 2000) return '#e67e22';
        return '#e74c3c';
    };
    $ms_badge = function (float $ms) use ($ms_color): string {
        $v = round($ms, 1) . ' ms';
        $c = $ms_color($ms);
        return "<span style='display:inline-block;padding:1px 7px;border-radius:10px;"
             . "font-size:11px;font-weight:bold;color:#fff;background:{$c}'>{$v}</span>";
    };
    $row_badge = function (int $n) use ($row_color): string {
        $c = $row_color($n);
        return "<span style='display:inline-block;padding:1px 7px;border-radius:10px;"
             . "font-size:11px;font-weight:bold;color:#fff;background:{$c}'>{$n}</span>";
    };

    // ── gather values ─────────────────────────────────────────────────────────
    $total       = (float)($d['total_ms']              ?? 0);
    $queryMs     = (float)($d['query_ms']              ?? 0);
    $fetchMs     = (float)($d['fetch_ms']              ?? 0);
    $calcMs      = (float)($d['php_calc_ms']           ?? 0);
    $renderMs    = (float)($d['render_ms']             ?? 0);
    $provMs      = (float)($d['provider_query_ms']     ?? 0);
    $loopAgeMs     = (float)($d['loop_age_ms']          ?? 0);
    $loopFacMs     = (float)($d['loop_facility_ms']     ?? 0);
    $loopUnserMs   = (float)($d['loop_unserialize_ms']  ?? 0);
    $loopListMs    = (float)($d['loop_list_ms']         ?? 0);
    $loopPrepMs    = (float)($d['loop_prep_ms']         ?? 0);
    $loopAssignMs  = (float)($d['loop_assigns_ms']      ?? 0);
    $loopOtherMs   = max(0.0, round($fetchMs - $loopListMs - $loopPrepMs - $loopAssignMs - $loopAgeMs - $loopFacMs, 2));
    $other       = max(0.0, round($total - $queryMs - $fetchMs - $calcMs - $renderMs - $provMs, 2));

    $phases = [
        'SQL Execute'     => $queryMs,
        'Row Fetch+Loop'  => $fetchMs,
        'Provider Lookup' => $provMs,
        'calculateEvents' => $calcMs,
        'Smarty Render'   => $renderMs,
        'Other'           => $other,
    ];
    arsort($phases);
    $slowest = (string)array_key_first($phases);

    $rowCount  = (int)($d['row_count']     ?? 0);
    $totalEvts = (int)($d['total_events']  ?? 0);
    $provRows  = (int)($d['provider_rows'] ?? 0);
    $farFuture = $d['far_future']          ?? [];
    $viewtype  = htmlspecialchars($d['viewtype']   ?? '');
    $range     = htmlspecialchars($d['date_range'] ?? '');

    $totalColor = $ms_color($total);

    // ── phase rows ────────────────────────────────────────────────────────────
    $phaseRows = '';
    foreach ($phases as $pname => $pms) {
        $pct     = ($total > 0) ? round($pms / $total * 100, 1) : 0;
        $rowBg   = ($pname === $slowest) ? 'background:#fff8e1;' : '';
        $icon    = ($pname === $slowest) ? '🐢 ' : '';
        $barColor = $ms_color($pms);
        $phaseRows .= "<tr style='{$rowBg}'>"
            . "<td style='padding:3px 7px'>{$icon}" . htmlspecialchars($pname) . "</td>"
            . "<td style='padding:3px 7px'>" . $ms_badge($pms) . "</td>"
            . "<td style='padding:3px 7px;min-width:110px'>"
            . "<div style='background:#ecf0f1;border-radius:3px;height:8px;overflow:hidden'>"
            . "<div style='background:{$barColor};height:8px;width:" . min(100, (int)$pct) . "%'></div></div>"
            . "<span style='font-size:10px;color:#7f8c8d'> {$pct}%</span></td>"
            . "</tr>\n";
    }

    // ── far-future warning block ──────────────────────────────────────────────
    $ffHtml = '';
    if (!empty($farFuture)) {
        $ffCount = count($farFuture);
        $ffRows  = '';
        foreach (array_slice($farFuture, 0, 15) as $ff) {
            $endLabel = (($ff['endDate'] ?? '') === '0000-00-00')
                ? "<span style='color:#e74c3c;font-weight:bold'>∞ no end</span>"
                : htmlspecialchars($ff['endDate'] ?? '');
            $ffRows .= "<tr>"
                . "<td style='padding:2px 5px'>" . (int)($ff['eid'] ?? 0) . "</td>"
                . "<td style='padding:2px 5px'>" . htmlspecialchars(substr($ff['title'] ?? '', 0, 30)) . "</td>"
                . "<td style='padding:2px 5px'>" . htmlspecialchars($ff['startDate'] ?? '') . "</td>"
                . "<td style='padding:2px 5px'>{$endLabel}</td>"
                . "</tr>\n";
        }
        if ($ffCount > 15) {
            $ffRows .= "<tr><td colspan='4' style='padding:2px 5px;color:#888'>…and " . ($ffCount - 15) . " more</td></tr>\n";
        }
        $ffHtml = "<div style='background:#fff3cd;border:1px solid #ffc107;border-radius:4px;"
            . "padding:8px;margin-bottom:8px;font-size:11px'>"
            . "<strong style='color:#c0392b'>⚠ {$ffCount} far-future / infinite recurring event(s)</strong>"
            . " – these iterate through <code>calculateEvents()</code> on every load."
            . "<details style='margin-top:4px'><summary style='cursor:pointer;color:#2980b9'>Show events</summary>"
            . "<table style='border-collapse:collapse;width:100%;margin-top:4px'>"
            . "<tr style='background:#2980b9;color:#fff'>"
            . "<th style='padding:2px 5px'>EID</th><th style='padding:2px 5px'>Title</th>"
            . "<th style='padding:2px 5px'>Start</th><th style='padding:2px 5px'>End Date</th></tr>"
            . $ffRows . "</table></details></div>";
    }

    // ── assemble HTML ─────────────────────────────────────────────────────────
    $btnBadge = "<span style='display:inline-block;padding:1px 6px;border-radius:10px;"
              . "font-size:11px;font-weight:bold;color:#fff;background:{$totalColor}'>"
              . round($total) . "ms</span>";

    $html  = "\n<!-- _CAL_DIAG_POPUP -->\n";
    $html .= "<style>"
           . "#_calDiagWrap{position:fixed;bottom:12px;right:12px;z-index:99999;"
           . "font-family:monospace;font-size:12px;line-height:1.4}"
           . "#_calDiagBtn{background:#2c3e50;color:#ecf0f1;border:none;border-radius:20px;"
           . "padding:5px 13px;cursor:pointer;font-size:12px;box-shadow:0 2px 8px rgba(0,0,0,.4)}"
           . "#_calDiagBtn:hover{background:#34495e}"
           . "#_calDiagPanel{display:none;background:#fff;border:1px solid #bdc3c7;border-radius:8px;"
           . "padding:14px;width:560px;max-height:78vh;overflow-y:auto;"
           . "box-shadow:0 6px 24px rgba(0,0,0,.25);margin-bottom:6px}"
           . "._cdTbl{border-collapse:collapse;width:100%;margin-bottom:6px}"
           . "._cdTbl th{background:#2980b9;color:#fff;padding:3px 7px;text-align:left;font-weight:normal}"
           . "._cdTbl td{border:1px solid #ddd;padding:3px 7px;vertical-align:middle}"
           . "._cdTbl tr:nth-child(even) td{background:#f0f7fd}"
           . "</style>\n";

    $html .= "<div id='_calDiagWrap'>\n"
           . "  <div id='_calDiagPanel'>\n";

    // header
    $html .= "    <div style='display:flex;justify-content:space-between;align-items:center;margin-bottom:8px'>\n"
           . "      <strong style='color:#2c3e50;font-size:13px'>📊 Calendar Load Diagnostics</strong>\n"
           . "      <button onclick=\"document.getElementById('_calDiagPanel').style.display='none'\""
           . " style='background:none;border:none;cursor:pointer;font-size:15px;color:#95a5a6;line-height:1'>✕</button>\n"
           . "    </div>\n";

    // summary line
    $html .= "    <div style='margin-bottom:8px;color:#555;font-size:11px'>"
           . "<strong>View:</strong> {$viewtype}"
           . " &nbsp;|&nbsp; <strong>Range:</strong> {$range}"
           . " &nbsp;|&nbsp; <strong>Total load:</strong> " . $ms_badge($total)
           . "</div>\n";

    // far-future warning
    $html .= $ffHtml;

    // phase breakdown table
    $html .= "    <strong style='color:#2980b9;font-size:11px'>⏱ Phase Breakdown</strong>\n"
           . "    <table class='_cdTbl' style='margin-top:4px'>\n"
           . "      <tr><th>Phase</th><th>Time</th><th>Share of total</th></tr>\n"
           . $phaseRows
           . "    </table>\n";

    // query & row stats
    $html .= "    <strong style='color:#2980b9;font-size:11px'>🗄 Query &amp; Row Stats</strong>\n"
           . "    <table class='_cdTbl' style='margin-top:4px'>\n"
           . "      <tr><th>Metric</th><th>Value</th></tr>\n"
           . "      <tr><td>SQL Execute time</td><td>" . $ms_badge($queryMs) . "</td></tr>\n"
           . "      <tr><td>Row fetch + PHP assign loop</td><td>" . $ms_badge($fetchMs) . "</td></tr>\n"
           . "      <tr><td>Raw DB rows returned</td><td>" . $row_badge($rowCount) . " rows</td></tr>\n"
           . "      <tr><td>Events placed in view</td><td>" . $row_badge($totalEvts) . " events</td></tr>\n"
           . "      <tr><td>Provider lookup / count</td><td>"
           .          $ms_badge($provMs) . " / {$provRows} providers</td></tr>\n"
           . "      <tr><td>Far-future recurring events</td><td>"
           . (count($farFuture) > 0
                ? "<span style='color:#e74c3c;font-weight:bold'>" . count($farFuture) . " ⚠</span>"
                : "<span style='color:#27ae60'>0 ✓</span>")
           . "</td></tr>\n"
           . "    </table>\n";

    // sub-loop breakdown table (only shown if data was collected)
    if ($loopListMs > 0 || $loopPrepMs > 0 || $loopAssignMs > 0) {
        $avg = function(float $ms) use ($rowCount): string { return ''; }; // unused, inlined below
        $r   = $rowCount > 0 ? $rowCount : 1;
        $html .= "    <strong style='color:#2980b9;font-size:11px'>🔬 Per-Row Breakdown (inside loop)</strong>\n"
               . "    <table class='_cdTbl' style='margin-top:4px'>\n"
               . "      <tr><th>Phase (×{$rowCount} rows)</th><th>Total time</th><th>Avg / row</th></tr>\n"
               . "      <tr><td>list() unpack + ADOdb fields</td><td>" . $ms_badge($loopListMs)
               .        "</td><td>" . $ms_badge(round($loopListMs / $r, 3)) . "</td></tr>\n"
               . "      <tr><td>Plain field assignments</td><td>" . $ms_badge($loopAssignMs)
               .        "</td><td>" . $ms_badge(round($loopAssignMs / $r, 3)) . "</td></tr>\n"
               . "      <tr><td>pcVarPrep (title + hometext)</td><td>" . $ms_badge($loopPrepMs)
               .        "</td><td>" . $ms_badge(round($loopPrepMs / $r, 3)) . "</td></tr>\n"
               . "      <tr><td>patient_age inline calc</td><td>" . $ms_badge($loopAgeMs)
               .        "</td><td>" . $ms_badge(round($loopAgeMs / $r, 3)) . "</td></tr>\n"
               . "      <tr><td>Unaccounted / overhead</td><td>" . $ms_badge($loopOtherMs)
               .        "</td><td>" . $ms_badge(round($loopOtherMs / $r, 3)) . "</td></tr>\n"
               . "    </table>\n";
    }

    // footer
    $html .= "    <div style='color:#95a5a6;font-size:10px;margin-top:6px;text-align:right'>"
           . "Slowest phase: <strong style='color:#e74c3c'>" . htmlspecialchars($slowest) . "</strong>"
           . " &nbsp;|&nbsp;"
           . "<a href='/interface/main/calendar/cal_diag.php' target='adm'"
           . " style='color:#3498db'>Full diag page →</a>"
           . "</div>\n";

    $html .= "  </div>\n"; // /_calDiagPanel

    // the toggle button (shown permanently at bottom-right)
    $html .= "  <button id='_calDiagBtn'"
           . " onclick=\"var p=document.getElementById('_calDiagPanel');"
           . "p.style.display=(p.style.display==='block')?'none':'block'\">"
           . "📊 Cal Diag {$btnBadge}</button>\n";

    $html .= "</div>\n"; // /_calDiagWrap
    $html .= "<!-- /_CAL_DIAG_POPUP -->\n";
    return $html;
}

function fillBlocks($td, &$ar)
{
    if (strlen($td) > 0 && !isset($ar[$td]['blocks'])) {
            $ar[$td]['blocks'] = array();
        for ($j = 0; $j < 48; $j++) {
            $ar[strval($td)]['blocks'][strval($j)] = array();
        }

            $ar[strval($td)]['blocks']["all_day"] = array();
    }
}
