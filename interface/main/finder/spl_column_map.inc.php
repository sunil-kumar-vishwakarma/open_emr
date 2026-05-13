<?php

/**
 * Maps real `set_patient_list_column` column names when DDL differs (e.g. missing `column_id`).
 *
 * Uses information_schema with explicit schema (sqlconf db name), then SHOW COLUMNS, then guesses.
 *
 * @return array{ok:bool,id:?string,vis:?string,id_esc:?string,vis_esc:?string}
 */
function splColumnMapForSetPatientList()
{
    $map = ['ok' => false, 'id' => null, 'vis' => null, 'id_esc' => null, 'vis_esc' => null];

    $stringish = [
        'varchar', 'char', 'text', 'tinytext', 'mediumtext', 'longtext',
        'blob', 'tinyblob', 'mediumblob', 'longblob', 'json', 'enum', 'set',
    ];
    $numberish = [
        'tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'bit',
        'boolean', 'decimal', 'numeric', 'year', // year unlikely; DECIMAL(1,0) still works for 0/1
        'double', 'float', 'real',
    ];

    $cols = splDiscoverSetPatientListColumns();
    if (empty($cols)) {
        return $map;
    }

    /* Canonical names via scan (avoid Id vs id being collapsed in one keyed lookup). */
    $idCol = null;
    foreach ($cols as $c) {
        if (strtolower((string) $c['name']) === 'column_id') {
            $idCol = $c['name'];
            break;
        }
    }

    $visCol = null;
    foreach (['visible', 'is_visible', 'shown', 'active'] as $want) {
        foreach ($cols as $c) {
            if (strtolower((string) $c['name']) === $want) {
                $visCol = $c['name'];
                break 2;
            }
        }
    }

    if ($idCol === null) {
        foreach ($cols as $c) {
            if (strtolower((string) $c['name']) === 'user_id') {
                continue;
            }

            if (in_array($c['type'], $stringish, true)) {
                $idCol = $c['name'];
                break;
            }
        }
    }

    if ($visCol === null) {
        foreach ($cols as $c) {
            if (strtolower((string) $c['name']) === 'user_id') {
                continue;
            }

            $ln = strtolower((string) $c['name']);
            if ($idCol !== null && strtolower((string) $idCol) === $ln) {
                continue;
            }

            if (in_array($c['type'], $numberish, true)) {
                $visCol = $c['name'];
                break;
            }
        }
    }

    $nonUid = [];
    foreach ($cols as $c) {
        if (strtolower((string) $c['name']) === 'user_id') {
            continue;
        }

        $nonUid[] = $c;
    }

    /* Two columns beside user_id: treat as field + visibility */
    if (count($nonUid) === 2) {
        if ($idCol === null) {
            $idCol = $nonUid[0]['name'];
        }

        if ($visCol === null) {
            $visCol = $nonUid[1]['name'];
        }
    }

    /* Extra columns / odd types */
    if ($idCol === null || $visCol === null) {
        foreach ($nonUid as $c) {
            if ($idCol === null && in_array($c['type'], $stringish, true)) {
                $idCol = $c['name'];
                break;
            }
        }

        foreach ($nonUid as $c) {
            if (strtolower((string) $c['name']) === strtolower((string) ($idCol ?? ''))) {
                continue;
            }

            if ($visCol === null && in_array($c['type'], $numberish, true)) {
                $visCol = $c['name'];
                break;
            }
        }
    }

    /* Last resort by column order */
    if (count($nonUid) >= 2 && ($idCol === null || $visCol === null)) {
        if ($idCol === null) {
            $idCol = $nonUid[0]['name'];
        }

        if ($visCol === null) {
            foreach ($nonUid as $c) {
                if (strtolower((string) $c['name']) === strtolower((string) $idCol)) {
                    continue;
                }

                $visCol = $c['name'];
                break;
            }
        }
    }

    $outId = null;
    $outVis = null;
    splEnsureSplDistinctIdentifiers($nonUid, $stringish, $numberish, $idCol, $visCol, $outId, $outVis);
    $idCol = $outId;
    $visCol = $outVis;

    if ($idCol === null || $visCol === null || strtolower((string) $idCol) === strtolower((string) $visCol)) {
        return $map;
    }

    $id_esc = splSqlIdentEsc($idCol);
    $vis_esc = splSqlIdentEsc($visCol);
    if ($id_esc === null || $vis_esc === null) {
        return $map;
    }

    $map['ok'] = true;
    $map['id'] = $idCol;
    $map['vis'] = $visCol;
    $map['id_esc'] = $id_esc;
    $map['vis_esc'] = $vis_esc;

    return $map;
}

/**
 * @param array<int,array{name:string,type:string}> $nonUid
 * @param array<int,string>                         $stringish
 * @param array<int,string>                         $numberish
 * @param null|string                               $idColGuess
 * @param null|string                               $visGuess
 *
 * @return void
 */
function splEnsureSplDistinctIdentifiers($nonUid, $stringish, $numberish, $idColGuess, $visGuess, &$idCol, &$visCol)
{
    $idCol = $idColGuess;
    $visCol = $visGuess;

    if (
        $idCol !== null
        && $visCol !== null
        && strtolower((string) $idCol) !== strtolower((string) $visCol)
    ) {
        return;
    }

    $idCol = null;
    $visCol = null;

    foreach ($nonUid as $c) {
        if (strtolower((string) $c['name']) === 'column_id') {
            $idCol = $c['name'];
            break;
        }
    }

    foreach ($nonUid as $c) {
        $ln = strtolower((string) $c['name']);
        if ($idCol !== null && $ln === strtolower((string) $idCol)) {
            continue;
        }

        if (in_array($ln, ['visible', 'is_visible'], true)) {
            $visCol = $c['name'];
            break;
        }
    }

    if (
        ($idCol === null || $visCol === null || strtolower((string) $idCol) === strtolower((string) $visCol))
    ) {
        foreach ($nonUid as $c) {
            if (in_array($c['type'], $stringish, true)) {
                $idCol = $c['name'];
                break;
            }
        }

        foreach ($nonUid as $c) {
            if (strtolower((string) $c['name']) === strtolower((string) ($idCol ?? ''))) {
                continue;
            }

            if (in_array($c['type'], $numberish, true)) {
                $visCol = $c['name'];
                break;
            }
        }
    }

    if (
        ($idCol === null || $visCol === null || strtolower((string) $idCol) === strtolower((string) $visCol))
        && count($nonUid) >= 2
    ) {
        $idCol = $nonUid[0]['name'];
        foreach ($nonUid as $idx => $c) {
            if ($idx === 0) {
                continue;
            }

            if (strtolower((string) $c['name']) !== strtolower((string) $idCol)) {
                $visCol = $c['name'];
                break;
            }
        }
    }
}

/**
 * @return list<array{name:string,type:string}>
 */
function splDiscoverSetPatientListColumns()
{
    $cols = [];

    $db = $GLOBALS['sqlconf']['dbase'] ?? '';
    if (!is_string($db) || $db === '') {
        $cols = splColumnsFromInformationSchema(null);
        if (!empty($cols)) {
            return $cols;
        }

        return splColumnsFromShowColumns();
    }

    $cols = splColumnsFromInformationSchema($db);
    if (!empty($cols)) {
        return $cols;
    }

    return splColumnsFromShowColumns();
}

/**
 * @param ?string $schema exact database name from sqlconf; null = WHERE table_schema = DATABASE()
 *
 * @return list<array{name:string,type:string}>
 */
function splColumnsFromInformationSchema($schema)
{
    $cols = [];
    if ($schema !== null && $schema !== '') {
        $r = sqlStatement(
            "SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.columns " .
                "WHERE table_schema = ? AND LOWER(table_name) = ? " .
                "ORDER BY ORDINAL_POSITION",
            [$schema, 'set_patient_list_column']
        );
    } else {
        $r = sqlStatement(
            "SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.columns " .
                "WHERE table_schema = DATABASE() AND LOWER(table_name) = ? " .
                "ORDER BY ORDINAL_POSITION",
            ['set_patient_list_column']
        );
    }

    while ($row = sqlFetchArray($r)) {
        if (!is_array($row)) {
            continue;
        }
        [$name, $type] = splRowFieldAndBaseType($row);
        if ($name === '') {
            continue;
        }

        $cols[] = ['name' => $name, 'type' => $type];
    }

    return $cols;
}

/**
 * @return list<array{name:string,type:string}>
 */
function splColumnsFromShowColumns()
{
    $cols = [];
    $r = sqlStatement('SHOW COLUMNS FROM `set_patient_list_column`');
    while ($row = sqlFetchArray($r)) {
        if (!is_array($row)) {
            continue;
        }
        [$name, $type] = splRowFieldAndBaseType($row);
        if ($name === '') {
            continue;
        }

        $cols[] = ['name' => $name, 'type' => $type];
    }

    return $cols;
}

/**
 * information_schema: column_name, data_type | SHOW COLUMNS: Field, Type
 *
 * @return array{0:string,1:string} [ field name, base type e.g. varchar ]
 */
function splRowFieldAndBaseType(array $row)
{
    $lc = array_change_key_case($row, CASE_LOWER);
    $field = $lc['column_name'] ?? $lc['field'] ?? '';
    $typeSrc = $lc['data_type'] ?? $lc['type'] ?? '';

    if ($field === '') {
        foreach ($row as $k => $v) {
            if (is_int($k)) {
                if ($k === 0 && $v !== null && $v !== '') {
                    $field = (string) $v;
                    break;
                }
            }
        }
    }

    if ($typeSrc === '' || $typeSrc === null) {
        foreach ($row as $k => $v) {
            if (is_int($k) && $k === 1 && $v !== null && $v !== '') {
                $typeSrc = $v;
                break;
            }
        }
        if (($typeSrc === '' || $typeSrc === null) && array_key_exists(1, $row)) {
            $typeSrc = $row[1];
        }
    }

    $field = (string) $field;

    return [$field, splMysqlTypeBase((string) $typeSrc)];
}

function splMysqlTypeBase($raw)
{
    $t = strtolower(trim($raw));
    if ($t !== '' && preg_match('/^([a-z]+)/', $t, $m)) {
        return strtolower($m[1]);
    }

    return '';
}

/**
 * @param string $name COLUMN_NAME from information_schema
 *
 * @return null|string escaped identifier (`name`)
 */
function splSqlIdentEsc($name)
{
    if (!is_string($name) || $name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        return null;
    }

    return '`' . str_replace('`', '``', $name) . '`';
}

/**
 * Read column_id + visible from a SELECT row (ADODB may lowercase keys).
 *
 * @return array{0:?string,1:int} [column_id, visible]
 */
function splRowGetColumnIdVisible(array $row)
{
    $r = array_change_key_case($row, CASE_LOWER);
    $cid = $r['column_id'] ?? null;
    if ($cid !== null) {
        $cid = (string) $cid;
    }

    return [$cid, (int) ($r['visible'] ?? 0)];
}

/** Single-row sentinel for merged JSON prefs (`prefs_json`). */
function splMergedPrefsSentinel()
{
    return '__spl_prefs__';
}

/**
 * Optional MEDIUMTEXT/json column storing all toggles — see contrib/set_patient_list_column_add_prefs_json.sql.
 *
 * @return null|array{esc:string,name:string}
 */
function splPrefsJsonColumnMeta()
{
    foreach (splDiscoverSetPatientListColumns() as $c) {
        $ln = strtolower((string) $c['name']);
        if (!in_array($ln, ['prefs_json', 'spl_prefs', 'preferences'], true)) {
            continue;
        }

        $esc = splSqlIdentEsc($c['name']);
        if ($esc === null) {
            continue;
        }

        return ['esc' => $esc, 'name' => $c['name']];
    }

    return null;
}

/** @return list<string> lowercased PRIMARY KEY column names in order */
function splSetPatientListPrimaryKeyColumnsOrdered()
{
    $rows = [];
    $r = sqlStatement("SHOW KEYS FROM `set_patient_list_column` WHERE Key_name = 'PRIMARY'");
    while ($row = sqlFetchArray($r)) {
        if (!is_array($row)) {
            continue;
        }

        $row = array_change_key_case($row, CASE_LOWER);
        $nm = $row['column_name'] ?? '';
        if ($nm === '') {
            continue;
        }

        $seq = isset($row['seq_in_index']) ? (int) $row['seq_in_index'] : 0;
        $rows[] = ['seq' => $seq, 'nm' => strtolower((string) $nm)];
    }

    if (empty($rows)) {
        return [];
    }

    usort(
        $rows,
        static function ($a, $b) {
            return ($a['seq'] <=> $b['seq']) ?: strcmp($a['nm'], $b['nm']);
        }
    );

    return array_column($rows, 'nm');
}

/** One PK column `user_id` and per-field toggle columns (tinyint and/or varchar 0/1) — see contrib SQL dumps. */
function splSetPatientListIsWideBitmaskTable()
{
    $pk = splSetPatientListPrimaryKeyColumnsOrdered();

    return count($pk) === 1 && ($pk[0] ?? '') === 'user_id';
}

/** Physical column identifiers for toggles (excludes user_id). */
function splWideBitmaskTogglePhysicalNames()
{
    static $memo = null;
    if ($memo !== null) {
        return $memo;
    }

    $memo = [];
    /* tinyint + varchar/char: some installs store 0/1 in VARCHAR; those must participate in UPDATE/SELECT. */
    $allow = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'bit', 'boolean', 'varchar', 'char'];

    foreach (splDiscoverSetPatientListColumns() as $c) {
        $ln = strtolower((string) $c['name']);
        if ($ln === 'user_id') {
            continue;
        }

        if (in_array($ln, ['prefs_json', 'spl_prefs', 'preferences'], true)) {
            continue;
        }

        if (!in_array($c['type'], $allow, true)) {
            continue;
        }

        $memo[] = $c['name'];
    }

    return $memo;
}

/**
 * Canonical key matching patient_data field names ↔ wide bitmask column names despite
 * case and known spelling variants (e.g. interpretter ↔ Interpreter).
 */
function splWideFieldMatchKey($name): string
{
    $x = strtolower(trim((string) $name));
    if ($x === 'interpretter' || $x === 'interpreter') {
        return '__spl_interp__';
    }

    if ($x === 'migrantseasonal' || $x === 'migranteasonal') {
        return '__spl_migr__';
    }

    /* patient_data.updated_by ↔ wide column Updatedby (dump / naming variants). */
    if ($x === 'updated_by' || $x === 'updatedby') {
        return '__spl_updated_by__';
    }

    /* patient_data.program_added ↔ wide Programadded */
    if ($x === 'program_added' || $x === 'programadded') {
        return '__spl_program_added__';
    }

    return $x;
}

/** Map patient_data.COLUMN_NAME ↔ wide table Field (case-insensitive + known synonyms). */
function splWideMatchPatientFieldToPhysical($patientCol, array $physicalNames)
{
    if (!is_string($patientCol) || $patientCol === '') {
        return null;
    }

    $keyPd = splWideFieldMatchKey($patientCol);
    foreach ($physicalNames as $phys) {
        if ($keyPd === splWideFieldMatchKey($phys)) {
            return (string) $phys;
        }
    }

    return null;
}

/**
 * Normalize wide-table stored toggle for checkboxes (tinyint or VARCHAR '0'/'1').
 */
function splWideToggleToInt($raw): int
{
    if ($raw === null) {
        return 0;
    }

    if (is_bool($raw)) {
        return $raw ? 1 : 0;
    }

    if (is_int($raw)) {
        return $raw !== 0 ? 1 : 0;
    }

    $s = trim((string) $raw);
    if ($s === '') {
        return 0;
    }

    if ($s === '1' || $s === '0') {
        return $s === '1' ? 1 : 0;
    }

    if (is_numeric($s)) {
        return ((float) $s) != 0.0 ? 1 : 0;
    }

    return 0;
}

function splWideRowValue(array $row, $physicalName)
{
    if (!is_string($physicalName)) {
        return null;
    }

    if (array_key_exists($physicalName, $row)) {
        return $row[$physicalName];
    }

    foreach ($row as $k => $v) {
        if (strtolower((string) $k) === strtolower($physicalName)) {
            return $v;
        }
    }

    return null;
}

/**
 * Per-user finder column visibility keyed by patient_data.COLUMN_NAME (0/1).
 * Empty map means prefs were not applied (caller should show all ptlistcols).
 *
 * @param list<string> $patientDataColumnNames
 *
 * @return array<string,int>
 */
function splPatientFinderColumnVisibility($userId, array $patientDataColumnNames)
{
    $userId = (int) $userId;
    $out = [];
    if ($userId < 1 || empty($patientDataColumnNames)) {
        return $out;
    }

    if (!sqlNumRows(sqlStatement("SHOW TABLES LIKE 'set_patient_list_column'"))) {
        return $out;
    }

    if (splSetPatientListIsWideBitmaskTable()) {
        $spr = sqlQuery(
            "SELECT * FROM `set_patient_list_column` WHERE user_id = ? LIMIT 1",
            [$userId]
        );
        $spr = is_array($spr) ? $spr : [];
        $physical = splWideBitmaskTogglePhysicalNames();
        foreach ($patientDataColumnNames as $pcol) {
            $phys = splWideMatchPatientFieldToPhysical($pcol, $physical);
            if ($phys === null) {
                continue;
            }

            $raw = splWideRowValue($spr, $phys);
            if ($raw === null) {
                continue;
            }

            $out[$pcol] = splWideToggleToInt($raw);
        }

        return $out;
    }

    $splMap = splColumnMapForSetPatientList();
    if (!$splMap['ok']) {
        return $out;
    }

    $canon = [];
    foreach ($patientDataColumnNames as $c) {
        $canon[strtolower($c)] = $c;
    }

    $sres = sqlStatement(
        "SELECT " . $splMap['id_esc'] . " AS column_id, " . $splMap['vis_esc'] . " AS visible " .
            "FROM set_patient_list_column WHERE user_id = ?",
        [$userId]
    );
    $sentLc = strtolower(splMergedPrefsSentinel());
    while ($srow = sqlFetchArray($sres)) {
        if (!is_array($srow)) {
            continue;
        }

        [$cid, $vis] = splRowGetColumnIdVisible($srow);
        if ($cid === null || $cid === '') {
            continue;
        }

        if (strtolower((string) $cid) === $sentLc) {
            continue;
        }

        $lk = strtolower($cid);
        $key = $canon[$lk] ?? $cid;
        $out[$key] = $vis;
    }

    $pj = splPrefsJsonColumnMeta();
    if ($pj !== null) {
        $crow = sqlQuery(
            "SELECT " . $pj['esc'] . " AS pj FROM set_patient_list_column WHERE user_id = ? "
                . "ORDER BY CHAR_LENGTH(COALESCE(" . $pj['esc'] . ",'')) DESC LIMIT 1",
            [$userId]
        );
        if (is_array($crow) && !empty($crow['pj'])) {
            $dec = json_decode((string) $crow['pj'], true);
            if (is_array($dec)) {
                foreach ($patientDataColumnNames as $c) {
                    if (!array_key_exists($c, $dec)) {
                        continue;
                    }

                    $out[$c] = (int) $dec[$c];
                }
            }
        }
    }

    return $out;
}

/**
 * Whether a ptlistcols option_id should appear in Patient Finder (header + grid).
 * When $visibility is empty, all pass. Special case: option_id "name" needs fname/lname/mname.
 *
 * @param array<string,int>     $visibility          column_name => 0|1 from prefs
 * @param array<string,string> $lowerToExactPatient map strtolower(column) -> exact COLUMN_NAME
 */
function splFinderPtlistOptionIsVisible($optionId, array $visibility, array $lowerToExactPatient): bool
{
    if ($visibility === []) {
        return true;
    }

    $oid = trim((string) $optionId);
    if (strcasecmp($oid, 'name') === 0) {
        foreach (['fname', 'lname', 'mname'] as $part) {
            $ex = $lowerToExactPatient[strtolower($part)] ?? null;
            if ($ex !== null && !empty($visibility[$ex])) {
                return true;
            }
        }

        return false;
    }

    $ex = $lowerToExactPatient[strtolower($oid)] ?? null;
    if ($ex === null) {
        return true;
    }

    return !empty($visibility[$ex]);
}
