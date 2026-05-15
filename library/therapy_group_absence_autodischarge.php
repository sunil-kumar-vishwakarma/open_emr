<?php

/**
 * When a patient cumulatively misses (Did Not Attend) a configured number of group
 * sessions in a given therapy group while still marked Active, set their group
 * enrollment to Discharged and notify the referral email from the intake (ABS) form.
 *
 * @package OpenEMR
 */

/**
 * @param int $pid
 * @param int $groupId
 * @param int $threshold
 * @return void
 */
function therapy_group_absence_maybe_discharge_pid(int $pid, int $groupId, int $threshold = 3): void
{
    if ($pid < 1 || $groupId < 1) {
        return;
    }

    $part = sqlQuery(
        "SELECT group_patient_status FROM therapy_groups_participants WHERE pid = ? AND group_id = ?",
        [$pid, $groupId]
    );
    if (empty($part) || (int) ($part['group_patient_status'] ?? 0) !== 10) {
        return;
    }

    $missed = sqlQuery(
        "SELECT COUNT(*) AS cnt
        FROM therapy_groups_participant_attendance tgpa
        INNER JOIN form_group_attendance fga
            ON fga.id = tgpa.form_id AND (fga.activity = 1 OR fga.activity IS NULL)
        INNER JOIN forms frm
            ON frm.form_id = tgpa.form_id
            AND frm.formdir = 'group_attendance'
            AND (frm.deleted = 0 OR frm.deleted IS NULL)
        WHERE tgpa.pid = ?
            AND fga.group_id = ?
            AND tgpa.meeting_patient_status = '?'",
        [$pid, $groupId]
    );
    $cnt = (int) ($missed['cnt'] ?? 0);
    if ($cnt < $threshold) {
        return;
    }

    $today = date('Y-m-d');
    sqlStatement(
        "UPDATE therapy_groups_participants SET
            group_patient_status = ?,
            group_patient_end = ?
        WHERE pid = ? AND group_id = ? AND group_patient_status = ?",
        [20, $today, $pid, $groupId, 10]
    );

    therapy_group_absence_send_referral_discharge_email($pid, $groupId, $cnt);
}

/**
 * @param int $pid
 * @param int $groupId
 * @param int $missedCount
 * @return bool
 */
function therapy_group_absence_send_referral_discharge_email(int $pid, int $groupId, int $missedCount): bool
{
    $referralRow = sqlQuery(
        "SELECT referral_source_email FROM abs_form_data WHERE pid = ? ORDER BY id DESC LIMIT 1",
        [$pid]
    );
    $to = trim((string) ($referralRow['referral_source_email'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $sender = trim((string) ($GLOBALS['patient_reminder_sender_email'] ?? ''));
    if ($sender === '' || !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
        error_log('therapy_group_absence_autodischarge: patient_reminder_sender_email is not a valid address; skip mail');
        return false;
    }

    $pt = sqlQuery("SELECT fname, lname, pid, pubpid FROM patient_data WHERE pid = ?", [$pid]);
    $grp = sqlQuery("SELECT group_name FROM therapy_groups WHERE group_id = ?", [$groupId]);

    $ptName = trim(($pt['fname'] ?? '') . ' ' . ($pt['lname'] ?? ''));
    $groupName = (string) ($grp['group_name'] ?? '');
    $pub = (string) ($pt['pubpid'] ?? $pid);

    $subject = xl('Group therapy discharge notice') . ' — ' . $ptName;
    $plain = xl('The following patient has been automatically discharged from group therapy after missing three or more group sessions recorded as Did Not Attend.') . "\n\n"
        . xl('Patient') . ': ' . $ptName . "\n"
        . xl('Patient ID') . ': ' . $pub . "\n"
        . xl('Group') . ': ' . $groupName . "\n"
        . xl('Did Not Attend session count') . ': ' . $missedCount . "\n";

    require_once(dirname(__FILE__) . "/classes/postmaster.php");
    $mail = new MyMailer();
    $mail->ClearAllRecipients();
    $mail->AddReplyTo($sender, xl('Practice'));
    $mail->SetFrom($sender, xl('Practice'));
    $mail->AddAddress($to);
    $mail->Subject = $subject;
    $mail->AltBody = $plain;
    $mail->MsgHTML(nl2br(htmlspecialchars($plain, ENT_QUOTES, 'UTF-8')));
    $mail->IsHTML(true);

    if (!$mail->Send()) {
        error_log('therapy_group_absence_autodischarge mail error: ' . errorLogEscape((string) $mail->ErrorInfo));
        return false;
    }

    return true;
}
