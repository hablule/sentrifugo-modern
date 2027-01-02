<?php

/*********************************************************************************
 *  This file is part of Sentrifugo-Modern.
 *  Copyright (C) 2026 Hablul.
 *
 *  Sentrifugo-Modern is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  Sentrifugo-Modern is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with Sentrifugo-Modern.  If not, see <http://www.gnu.org/licenses/>.
 *
 *
 ********************************************************************************/

/**
 * Sentrifugo Schedule Resolver Service
 *
 * Resolves an employee's effective daily work schedule, shift window(s),
 * rotating cycle offsets, single-date exceptions, rest-day status (for passive
 * consumption by HolidayEngine), and optional HolidayEngine overlays.
 * Complies with SSOT v7.1.1.
 *
 * @category   Library
 * @package    Sentrifugo_Service
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Sentrifugo_Service_ScheduleResolver
{
    /** @var Zend_Db_Adapter_Abstract|null */
    protected $_db;

    /** @var object|null */
    protected $_holidayEngine;

    /**
     * Constructor with optional adapter and HolidayEngine injection for testability.
     *
     * @param Zend_Db_Adapter_Abstract|null $db
     * @param object|null                   $holidayEngine
     */
    public function __construct(?Zend_Db_Adapter_Abstract $db = null, $holidayEngine = null)
    {
        $this->_db            = $db;
        $this->_holidayEngine = $holidayEngine;
    }

    /**
     * Lazy-loads the default Zend DB adapter.
     *
     * @return Zend_Db_Adapter_Abstract
     */
    protected function _getDb(): Zend_Db_Adapter_Abstract
    {
        if ($this->_db === null) {
            $this->_db = Zend_Db_Table::getDefaultAdapter();
        }
        return $this->_db;
    }

    /**
     * Lazy-loads the HolidayEngine service.
     *
     * @return object
     */
    protected function _getHolidayEngine()
    {
        if ($this->_holidayEngine === null) {
            $this->_holidayEngine = new Sentrifugo_Service_HolidayEngine();
        }
        return $this->_holidayEngine;
    }

    /* =================================================================================
     * GROUP 1: PURE MATHEMATICAL RESOLVERS
     * ================================================================================= */

    /**
     * Calculates the 1-based slot day_index for a target date given a schedule pattern.
     *
     * @param string $cycleType
     * @param int    $cycleLength
     * @param string $anchorDate
     * @param int    $cycleStartOffset
     * @param string $targetDate
     * @return int
     */
    public function calculateCycleDayIndex(
        string $cycleType,
        int $cycleLength,
        string $anchorDate,
        int $cycleStartOffset,
        string $targetDate
    ): int {
        $dtTarget = new DateTime($targetDate);

        if ($cycleType === 'DAILY') {
            return 1;
        }

        if ($cycleType === 'WEEKLY') {
            // ISO-8601: 1 = Monday ... 7 = Sunday
            return (int) $dtTarget->format('N');
        }

        if ($cycleType === 'MONTHLY') {
            $dom = (int) $dtTarget->format('j');
            return min(max(1, $dom), max(1, $cycleLength));
        }

        if ($cycleType === 'FLEXIBLE') {
            if ($cycleLength === 7) {
                return (int) $dtTarget->format('N');
            }
            if ($cycleLength <= 1) {
                return 1;
            }
        }

        // ROTATING (or multi-day FLEXIBLE): positive modulo arithmetic handles pre-anchor dates cleanly
        $len      = max(1, $cycleLength);
        $dtAnchor = new DateTime($anchorDate);
        $daysDiff = (int) $dtAnchor->diff($dtTarget)->format('%r%a');
        $zeroIdx  = (($daysDiff + $cycleStartOffset) % $len + $len) % $len;

        return $zeroIdx + 1;
    }

    /**
     * Computes concrete Y-m-d H:i:s start/end boundaries for a shift on a business date,
     * advancing the end timestamp by +1 day when is_overnight = 1.
     *
     * @param string $businessDate
     * @param string $startTime
     * @param string $endTime
     * @param int    $isOvernight
     * @return array ['start_at' => string, 'end_at' => string]
     */
    public function computeShiftWindow(string $businessDate, string $startTime, string $endTime, int $isOvernight): array
    {
        $normStart = strlen($startTime) === 5 ? "{$startTime}:00" : $startTime;
        $normEnd   = strlen($endTime) === 5 ? "{$endTime}:00" : $endTime;

        $startAt = "{$businessDate} {$normStart}";
        if ($isOvernight === 1) {
            $nextDay = (new DateTime($businessDate))->modify('+1 day')->format('Y-m-d');
            $endAt   = "{$nextDay} {$normEnd}";
        } else {
            $endAt   = "{$businessDate} {$normEnd}";
        }

        return [
            'start_at' => $startAt,
            'end_at'   => $endAt,
        ];
    }

    /* =================================================================================
     * GROUP 2: SINGLE-DAY & BULK RANGE RESOLUTION
     * ================================================================================= */

    /**
     * Resolves an employee's effective schedule, shifts, and optional holiday overlay for a single date.
     *
     * @param int    $employeeId
     * @param string $date                 (Y-m-d)
     * @param bool   $includeHolidayOverlay
     * @return array
     */
    public function resolveEmployeeDay(int $employeeId, string $date, bool $includeHolidayOverlay = false): array
    {
        $range = $this->resolveEmployeeRange($employeeId, $date, $date, $includeHolidayOverlay);
        return $range[$date];
    }

    /**
     * Bulk-resolves an employee's daily schedule across [startDate, endDate] without N+1 queries.
     *
     * @param int    $employeeId
     * @param string $startDate             (Y-m-d)
     * @param string $endDate               (Y-m-d)
     * @param bool   $includeHolidayOverlay
     * @return array<string, array>         Keyed by Y-m-d
     * @throws InvalidArgumentException
     */
    public function resolveEmployeeRange(
        int $employeeId,
        string $startDate,
        string $endDate,
        bool $includeHolidayOverlay = false
    ): array {
        $dtStart = new DateTime($startDate);
        $dtEnd   = new DateTime($endDate);
        if ($dtEnd < $dtStart) {
            throw new InvalidArgumentException('End date cannot be earlier than start date.');
        }

        $db              = $this->_getDb();
        $defaultTimezone = $this->_fetchDefaultTimezoneName();
        $exceptionsByDay = $this->_fetchExceptionsByDate($employeeId, $startDate, $endDate);
        $assignments     = $this->_fetchAssignmentsForRange($employeeId, $startDate, $endDate);

        // Collect all schedule IDs touched to fetch slots/shifts in bulk
        $scheduleIds = [];
        foreach ($assignments as $asn) {
            $scheduleIds[] = (int) $asn['schedule_id'];
        }
        $scheduleIds = array_values(array_unique($scheduleIds));
        $slotsBySch  = !empty($scheduleIds) ? $this->_fetchSlotsAndShiftsForSchedules($scheduleIds) : [];

        // Fetch exception shift metadata in bulk if any exceptions define shift_id
        $excShiftIds = [];
        foreach ($exceptionsByDay as $exc) {
            if (!empty($exc['shift_id'])) {
                $excShiftIds[] = (int) $exc['shift_id'];
            }
        }
        $excShiftsById = !empty($excShiftIds) ? $this->_fetchShiftsByIds(array_unique($excShiftIds)) : [];

        $holidaysByDate = $includeHolidayOverlay
            ? $this->_fetchEligibleHolidaysByDate($employeeId, $startDate, $endDate)
            : [];

        $results = [];
        $cursor  = clone $dtStart;

        while ($cursor <= $dtEnd) {
            $dateStr    = $cursor->format('Y-m-d');
            $assignment = $this->_matchAssignmentForDate($assignments, $dateStr);
            $tzName     = ($assignment && !empty($assignment['timezone_name']))
                ? $assignment['timezone_name']
                : $defaultTimezone;

            $dayRecord = [
                'date'             => $dateStr,
                'employee_id'      => $employeeId,
                'assigned'         => ($assignment !== null),
                'schedule_id'      => $assignment ? (int) $assignment['schedule_id'] : null,
                'schedule_code'    => $assignment ? $assignment['schedule_code'] : null,
                'schedule_name'    => $assignment ? $assignment['schedule_name'] : null,
                'timezone'         => $tzName,
                'source'           => 'UNASSIGNED',
                'day_index'        => null,
                'slot_label'       => null,
                'is_working_day'   => false,
                'is_rest_day'      => false,
                'expected_minutes' => 0,
                'shifts'           => [],
                'exception'        => null,
                'holiday'          => null,
            ];

            if (isset($exceptionsByDay[$dateStr])) {
                $exc = $exceptionsByDay[$dateStr];
                $dayRecord['exception'] = [
                    'id'             => (int) $exc['id'],
                    'exception_type' => $exc['exception_type'],
                    'reason'         => $exc['reason'],
                    'shift_id'       => $exc['shift_id'] ? (int) $exc['shift_id'] : null,
                ];

                if ($exc['exception_type'] === 'REST_DAY') {
                    $dayRecord['source']         = 'EXCEPTION_REST';
                    $dayRecord['is_working_day'] = false;
                    $dayRecord['is_rest_day']    = true;
                    $dayRecord['slot_label']     = 'Rest Override';
                } else {
                    $dayRecord['source']         = 'EXCEPTION_' . $exc['exception_type'];
                    $dayRecord['is_working_day'] = true;
                    $dayRecord['is_rest_day']    = false;
                    $dayRecord['slot_label']     = ($exc['exception_type'] === 'WORKING_DAY') ? 'Compensatory Workday' : 'Shift Override';

                    $sid = (int) $exc['shift_id'];
                    if (isset($excShiftsById[$sid])) {
                        $builtShift = $this->_formatShiftEntry($excShiftsById[$sid], $dateStr, 1);
                        $dayRecord['shifts'][]         = $builtShift;
                        $dayRecord['expected_minutes'] = (int) $builtShift['expected_work_minutes'];
                    }
                }
            } elseif ($assignment !== null) {
                $schId    = (int) $assignment['schedule_id'];
                $dayIndex = $this->calculateCycleDayIndex(
                    $assignment['cycle_type'],
                    (int) $assignment['cycle_length_days'],
                    $assignment['anchor_date'],
                    (int) $assignment['cycle_start_offset'],
                    $dateStr
                );
                $dayRecord['day_index'] = $dayIndex;

                if (isset($slotsBySch[$schId][$dayIndex])) {
                    $slot = $slotsBySch[$schId][$dayIndex];
                    $dayRecord['slot_label'] = $slot['slot_label'];

                    if ((int) $slot['is_working_day'] === 1) {
                        $dayRecord['source']         = 'SCHEDULE';
                        $dayRecord['is_working_day'] = true;
                        $dayRecord['is_rest_day']    = false;
                        $totalExp                    = 0;

                        foreach ($slot['shifts'] as $sh) {
                            $built = $this->_formatShiftEntry($sh, $dateStr, (int) $sh['shift_sequence']);
                            $dayRecord['shifts'][] = $built;
                            $totalExp += (int) $built['expected_work_minutes'];
                        }
                        $dayRecord['expected_minutes'] = $totalExp;
                    } else {
                        $dayRecord['source']         = 'SCHEDULE_REST';
                        $dayRecord['is_working_day'] = false;
                        $dayRecord['is_rest_day']    = true;
                    }
                } else {
                    $dayRecord['source']         = 'SCHEDULE_REST';
                    $dayRecord['is_working_day'] = false;
                    $dayRecord['is_rest_day']    = true;
                    $dayRecord['slot_label']     = "Day {$dayIndex}";
                }
            }

            if ($includeHolidayOverlay && isset($holidaysByDate[$dateStr])) {
                $dayRecord['holiday'] = $holidaysByDate[$dateStr];
            }

            $results[$dateStr] = $dayRecord;
            $cursor->modify('+1 day');
        }

        return $results;
    }

    /* =================================================================================
     * GROUP 3: PASSIVE PROVIDER HELPERS FOR HOLIDAYENGINE
     * ================================================================================= */

    /**
     * Returns true if the employee's resolved schedule treats $date as a Rest Day.
     * Strictly excludes holiday overlays so HolidayEngine can consume it passively.
     *
     * @param int    $employeeId
     * @param string $date
     * @return bool
     */
    public function isRestDay(int $employeeId, string $date): bool
    {
        $resolved = $this->resolveEmployeeDay($employeeId, $date, false);
        return (bool) $resolved['is_rest_day'];
    }

    /**
     * Returns ISO-8601 weekday integers (1=Mon..7=Sun) designated as Rest Days
     * for a WEEKLY schedule (defaults to [6, 7] if schedule is non-weekly or missing).
     *
     * @param int $scheduleId
     * @return int[]
     */
    public function getRestDaysForSchedule(int $scheduleId): array
    {
        $db = $this->_getDb();
        $schedule = $db->fetchRow(
            $db->select()
                ->from('main_schedule', ['cycle_type'])
                ->where('id = ?', $scheduleId)
                ->where('isactive = ?', 1)
        );

        if (!$schedule || $schedule['cycle_type'] !== 'WEEKLY') {
            return [6, 7];
        }

        $restDays = $db->fetchCol(
            $db->select()
                ->from('main_schedule_slot', 'day_index')
                ->where('schedule_id = ?', $scheduleId)
                ->where('is_working_day = ?', 0)
                ->where('isactive = ?', 1)
                ->order('day_index ASC')
        );

        return !empty($restDays) ? array_map('intval', $restDays) : [];
    }

    /* =================================================================================
     * GROUP 4: INTERNAL DATA FETCHERS
     * ================================================================================= */

    /**
     * Fetches active schedule assignments overlapping [startDate, endDate].
     *
     * @param int    $employeeId
     * @param string $startDate
     * @param string $endDate
     * @return array
     */
    protected function _fetchAssignmentsForRange(int $employeeId, string $startDate, string $endDate): array
    {
        $db = $this->_getDb();
        $select = $db->select()
            ->from(['mes' => 'main_emp_schedule'], [
                'id',
                'schedule_id',
                'timezone_id',
                'cycle_start_offset',
                'start_date',
                'end_date',
            ])
            ->joinInner(['sch' => 'main_schedule'], 'mes.schedule_id = sch.id', [
                'schedule_code'     => 'sch.code',
                'schedule_name'     => 'sch.name',
                'cycle_type'        => 'sch.cycle_type',
                'cycle_length_days' => 'sch.cycle_length_days',
                'anchor_date'       => 'sch.anchor_date',
            ])
            ->joinLeft(['tz' => 'main_timezone'], 'mes.timezone_id = tz.id', [
                'timezone_name' => 'tz.name',
            ])
            ->where('mes.employee_id = ?', $employeeId)
            ->where('mes.isactive = ?', 1)
            ->where('sch.isactive = ?', 1)
            ->where('mes.start_date <= ?', $endDate)
            ->where('mes.end_date IS NULL OR mes.end_date >= ?', $startDate)
            ->order('mes.start_date DESC');

        return $db->fetchAll($select);
    }

    /**
     * Fetches global default timezone from main_sitepreference, falling back to UTC.
     *
     * @return string
     */
    protected function _fetchDefaultTimezoneName(): string
    {
        $db = $this->_getDb();
        try {
            $tz = $db->fetchOne(
                $db->select()
                    ->from(['sp' => 'main_sitepreference'], [])
                    ->joinInner(['tz' => 'main_timezone'], 'sp.timezone_id = tz.id', ['tz.name'])
                    ->where('sp.isactive = ?', 1)
                    ->limit(1)
            );
            return !empty($tz) ? (string) $tz : 'UTC';
        } catch (\Throwable $e) {
            return 'UTC';
        }
    }

    /**
     * Queries eligible holidays per effective_date following the Holiday Downstream Contract:
     * Line -> Header join, evaluateEmployeeEligibility(), and priority/multiplier tie-breaker.
     *
     * @param int    $employeeId
     * @param string $startDate
     * @param string $endDate
     * @return array<string, array>
     */
    protected function _fetchEligibleHolidaysByDate(int $employeeId, string $startDate, string $endDate): array
    {
        $db = $this->_getDb();
        $select = $db->select()
            ->from(['hdl' => 'main_holiday_date_line'], [
                'effective_date' => 'hdl.effective_date',
                'line_id'        => 'hdl.id',
            ])
            ->joinInner(['hd' => 'main_holiday_date'], 'hdl.holiday_date_id = hd.id', [
                'holiday_date_id'    => 'hd.id',
                'holiday_id'         => 'hd.holiday_id',
                'work_policy'        => 'hd.work_policy',
                'is_paid'            => 'hd.is_paid',
                'is_mandatory'       => 'hd.is_mandatory',
                'payroll_multiplier' => 'hd.payroll_multiplier',
                'start_time'         => 'hd.start_time',
                'end_time'           => 'hd.end_time',
                'priority'           => 'hd.priority',
            ])
            ->joinInner(['h' => 'main_holiday'], 'hd.holiday_id = h.id', [
                'holiday_name' => 'h.name',
            ])
            ->where('hdl.effective_date >= ?', $startDate)
            ->where('hdl.effective_date <= ?', $endDate)
            ->where('hdl.isactive = ?', 1)
            ->where('hd.isactive = ?', 1)
            ->order(['hdl.effective_date ASC', 'hd.priority DESC', 'hd.payroll_multiplier DESC']);

        $rows          = $db->fetchAll($select);
        $holidayEngine = $this->_getHolidayEngine();
        $winners       = [];

        foreach ($rows as $row) {
            $effDate = $row['effective_date'];
            if (isset($winners[$effDate])) {
                continue; // Highest priority/multiplier winner already selected for this date
            }
            if ($holidayEngine->evaluateEmployeeEligibility($employeeId, (int) $row['holiday_date_id'])) {
                $winners[$effDate] = [
                    'holiday_date_id'    => (int) $row['holiday_date_id'],
                    'line_id'            => (int) $row['line_id'],
                    'holiday_name'       => $row['holiday_name'],
                    'work_policy'        => $row['work_policy'],
                    'is_paid'            => (int) $row['is_paid'],
                    'is_mandatory'       => (int) $row['is_mandatory'],
                    'payroll_multiplier' => (float) $row['payroll_multiplier'],
                    'start_time'         => substr((string) $row['start_time'], 0, 5),
                    'end_time'           => substr((string) $row['end_time'], 0, 5),
                ];
            }
        }

        return $winners;
    }

    /**
     * Fetches active schedule exceptions within [startDate, endDate] keyed by exception_date.
     *
     * @param int    $employeeId
     * @param string $startDate
     * @param string $endDate
     * @return array<string, array>
     */
    protected function _fetchExceptionsByDate(int $employeeId, string $startDate, string $endDate): array
    {
        $db = $this->_getDb();
        $rows = $db->fetchAll(
            $db->select()
                ->from('main_emp_schedule_exception')
                ->where('employee_id = ?', $employeeId)
                ->where('exception_date >= ?', $startDate)
                ->where('exception_date <= ?', $endDate)
                ->where('isactive = ?', 1)
        );

        $map = [];
        foreach ($rows as $row) {
            $map[$row['exception_date']] = $row;
        }
        return $map;
    }

    /**
     * Fetches shift definitions with Time Category colors keyed by shift_id.
     *
     * @param array $shiftIds
     * @return array<int, array>
     */
    protected function _fetchShiftsByIds(array $shiftIds): array
    {
        $db = $this->_getDb();
        $rows = $db->fetchAll(
            $db->select()
                ->from(['sh' => 'main_shift'], [
                    'id',
                    'code',
                    'name',
                    'start_time',
                    'end_time',
                    'is_overnight',
                    'is_flexible',
                    'core_start_time',
                    'core_end_time',
                    'expected_work_minutes',
                    'minimum_work_minutes',
                    'break_minutes',
                    'is_paid_break',
                    'grace_in_minutes',
                    'grace_out_minutes',
                ])
                ->joinInner(['tc' => 'main_time_category'], 'sh.time_category_id = tc.id', [
                    'color_hex'     => 'tc.color_hex',
                    'category_name' => 'tc.name',
                ])
                ->where('sh.id IN (?)', $shiftIds)
                ->where('sh.isactive != ?', 5)
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['id']] = $row;
        }
        return $map;
    }

    /**
     * Bulk-fetches slots and ordered shifts for a set of schedule IDs.
     *
     * @param array $scheduleIds
     * @return array<int, array<int, array>>
     */
    protected function _fetchSlotsAndShiftsForSchedules(array $scheduleIds): array
    {
        $db    = $this->_getDb();
        $slots = $db->fetchAll(
            $db->select()
                ->from('main_schedule_slot', ['id', 'schedule_id', 'day_index', 'slot_label', 'is_working_day'])
                ->where('schedule_id IN (?)', $scheduleIds)
                ->where('isactive = ?', 1)
                ->order(['schedule_id ASC', 'day_index ASC'])
        );

        if (empty($slots)) {
            return [];
        }

        $slotIds = array_map(static function ($s) {
            return (int) $s['id'];
        }, $slots);

        $shiftRows = $db->fetchAll(
            $db->select()
                ->from(['msss' => 'map_schedule_slot_shift'], ['schedule_slot_id', 'shift_sequence'])
                ->joinInner(['sh' => 'main_shift'], 'msss.shift_id = sh.id', [
                    'id',
                    'code',
                    'name',
                    'start_time',
                    'end_time',
                    'is_overnight',
                    'is_flexible',
                    'core_start_time',
                    'core_end_time',
                    'expected_work_minutes',
                    'minimum_work_minutes',
                    'break_minutes',
                    'is_paid_break',
                    'grace_in_minutes',
                    'grace_out_minutes',
                ])
                ->joinInner(['tc' => 'main_time_category'], 'sh.time_category_id = tc.id', [
                    'color_hex'     => 'tc.color_hex',
                    'category_name' => 'tc.name',
                ])
                ->where('msss.schedule_slot_id IN (?)', $slotIds)
                ->where('msss.isactive = ?', 1)
                ->where('sh.isactive != ?', 5)
                ->order(['msss.schedule_slot_id ASC', 'msss.shift_sequence ASC'])
        );

        $shiftsBySlot = [];
        foreach ($shiftRows as $sr) {
            $shiftsBySlot[(int) $sr['schedule_slot_id']][] = $sr;
        }

        $result = [];
        foreach ($slots as $slot) {
            $schId  = (int) $slot['schedule_id'];
            $dayIdx = (int) $slot['day_index'];
            $sid    = (int) $slot['id'];

            $result[$schId][$dayIdx] = [
                'slot_label'     => $slot['slot_label'],
                'is_working_day' => (int) $slot['is_working_day'],
                'shifts'         => $shiftsBySlot[$sid] ?? [],
            ];
        }

        return $result;
    }

    /**
     * Formats a raw shift row into a resolved business-date shift payload.
     *
     * @param array  $sh
     * @param string $dateStr
     * @param int    $sequence
     * @return array
     */
    protected function _formatShiftEntry(array $sh, string $dateStr, int $sequence): array
    {
        $window = $this->computeShiftWindow(
            $dateStr,
            (string) $sh['start_time'],
            (string) $sh['end_time'],
            (int) $sh['is_overnight']
        );

        return [
            'shift_id'              => (int) $sh['id'],
            'shift_sequence'        => $sequence,
            'code'                  => $sh['code'],
            'name'                  => $sh['name'],
            'category_name'         => $sh['category_name'],
            'color_hex'             => $sh['color_hex'],
            'start_time'            => substr((string) $sh['start_time'], 0, 5),
            'end_time'              => substr((string) $sh['end_time'], 0, 5),
            'scheduled_start_at'    => $window['start_at'],
            'scheduled_end_at'      => $window['end_at'],
            'is_overnight'          => (int) $sh['is_overnight'],
            'is_flexible'           => (int) $sh['is_flexible'],
            'core_start_time'       => !empty($sh['core_start_time']) ? substr((string) $sh['core_start_time'], 0, 5) : null,
            'core_end_time'         => !empty($sh['core_end_time']) ? substr((string) $sh['core_end_time'], 0, 5) : null,
            'expected_work_minutes' => (int) $sh['expected_work_minutes'],
            'minimum_work_minutes'  => (int) $sh['minimum_work_minutes'],
            'break_minutes'         => (int) $sh['break_minutes'],
            'is_paid_break'         => (int) $sh['is_paid_break'],
            'grace_in_minutes'      => (int) $sh['grace_in_minutes'],
            'grace_out_minutes'     => (int) $sh['grace_out_minutes'],
        ];
    }

    /**
     * Picks the assignment active on $dateStr from pre-fetched range assignments.
     *
     * @param array  $assignments
     * @param string $dateStr
     * @return array|null
     */
    protected function _matchAssignmentForDate(array $assignments, string $dateStr): ?array
    {
        foreach ($assignments as $asn) {
            $startsOk = ($asn['start_date'] <= $dateStr);
            $endsOk   = empty($asn['end_date']) || ($asn['end_date'] >= $dateStr);
            if ($startsOk && $endsOk) {
                return $asn;
            }
        }
        return null;
    }
}
