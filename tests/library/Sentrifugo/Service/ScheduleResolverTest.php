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

use PHPUnit\Framework\TestCase;
require_once dirname(__DIR__, 4) . '/library/Sentrifugo/Service/ScheduleResolver.php';

/**
 * Automated Unit & Integration Tests for Sentrifugo_Service_ScheduleResolver.
 * Complies with SSOT v7.1.1 (Section IX.4).
 *
 * @category   Tests
 * @package    Sentrifugo_Service
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class ScheduleResolverTest extends TestCase
{
    /** @var Zend_Db_Adapter_Abstract */
    protected $_db;

    /** @var bool */
    protected $_startedTransaction = false;

    /** @var int */
    protected $_employeeId;

    /** @var int */
    protected $_shiftDayId;

    /** @var int */
    protected $_shiftNightId;

    /** @var int */
    protected $_weeklyScheduleId;

    /** @var int */
    protected $_rotatingScheduleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->_db = Zend_Db_Table::getDefaultAdapter();

        if (!$this->_db->getConnection()->inTransaction()) {
            $this->_db->beginTransaction();
            $this->_startedTransaction = true;
        }

        $empId = (int) $this->_db->fetchOne(
            $this->_db->select()->from('main_employee', 'id')->where('isactive = ?', 1)->limit(1)
        );
        $this->assertGreaterThan(0, $empId, 'An active employee fixture is required in main_employee.');
        $this->_employeeId = $empId;

        $now = gmdate('Y-m-d H:i:s');

        // Insert isolated Time Category & Shifts
        $this->_db->insert('main_time_category', [
            'code'        => 'TEST_TC_' . uniqid(),
            'name'        => 'Test Time Cat ' . uniqid(),
            'color_hex'   => '#26A69A',
            'isactive'    => 1,
            'createddate' => $now,
        ]);
        $catId = (int) $this->_db->lastInsertId('main_time_category');

        $this->_db->insert('main_shift', [
            'time_category_id'      => $catId,
            'code'                  => 'TST_DAY_' . uniqid(),
            'name'                  => 'Test Day Shift ' . uniqid(),
            'start_time'            => '09:00:00',
            'end_time'              => '17:30:00',
            'is_overnight'          => 0,
            'expected_work_minutes' => 480,
            'break_minutes'         => 30,
            'isactive'              => 1,
            'createddate'           => $now,
        ]);
        $this->_shiftDayId = (int) $this->_db->lastInsertId('main_shift');

        $this->_db->insert('main_shift', [
            'time_category_id'      => $catId,
            'code'                  => 'TST_NGT_' . uniqid(),
            'name'                  => 'Test Night Shift ' . uniqid(),
            'start_time'            => '22:00:00',
            'end_time'              => '06:00:00',
            'is_overnight'          => 1,
            'expected_work_minutes' => 480,
            'break_minutes'         => 30,
            'is_paid_break'         => 1,
            'isactive'              => 1,
            'createddate'           => $now,
        ]);
        $this->_shiftNightId = (int) $this->_db->lastInsertId('main_shift');

        // Weekly Mon-Fri Schedule
        $this->_db->insert('main_schedule', [
            'code'              => 'TST_WK_' . uniqid(),
            'name'              => 'Test Weekly ' . uniqid(),
            'cycle_type'        => 'WEEKLY',
            'cycle_length_days' => 7,
            'anchor_date'       => '2026-01-05',
            'effective_from'    => '2026-01-01',
            'is_verified'       => 1,
            'isactive'          => 1,
            'createddate'       => $now,
        ]);
        $this->_weeklyScheduleId = (int) $this->_db->lastInsertId('main_schedule');

        for ($d = 1; $d <= 7; $d++) {
            $isWork = ($d <= 5) ? 1 : 0;
            $this->_db->insert('main_schedule_slot', [
                'schedule_id'    => $this->_weeklyScheduleId,
                'day_index'      => $d,
                'slot_label'     => "Day {$d}",
                'is_working_day' => $isWork,
                'isactive'       => 1,
                'createddate'    => $now,
            ]);
            if ($isWork === 1) {
                $slotId = (int) $this->_db->lastInsertId('main_schedule_slot');
                $this->_db->insert('map_schedule_slot_shift', [
                    'schedule_slot_id' => $slotId,
                    'shift_id'         => $this->_shiftDayId,
                    'shift_sequence'   => 1,
                    'isactive'         => 1,
                    'createddate'      => $now,
                ]);
            }
        }

        // Rotating 6-Day Schedule (4 Nights On / 2 Rest) anchored 2026-01-01
        $this->_db->insert('main_schedule', [
            'code'              => 'TST_ROT_' . uniqid(),
            'name'              => 'Test Rotating ' . uniqid(),
            'cycle_type'        => 'ROTATING',
            'cycle_length_days' => 6,
            'anchor_date'       => '2026-01-01',
            'effective_from'    => '2026-01-01',
            'is_verified'       => 1,
            'isactive'          => 1,
            'createddate'       => $now,
        ]);
        $this->_rotatingScheduleId = (int) $this->_db->lastInsertId('main_schedule');

        for ($d = 1; $d <= 6; $d++) {
            $isWork = ($d <= 4) ? 1 : 0;
            $this->_db->insert('main_schedule_slot', [
                'schedule_id'    => $this->_rotatingScheduleId,
                'day_index'      => $d,
                'slot_label'     => "Cycle Day {$d}",
                'is_working_day' => $isWork,
                'isactive'       => 1,
                'createddate'    => $now,
            ]);
            if ($isWork === 1) {
                $slotId = (int) $this->_db->lastInsertId('main_schedule_slot');
                $this->_db->insert('map_schedule_slot_shift', [
                    'schedule_slot_id' => $slotId,
                    'shift_id'         => $this->_shiftNightId,
                    'shift_sequence'   => 1,
                    'isactive'         => 1,
                    'createddate'      => $now,
                ]);
            }
        }

        // Clear any existing test employee assignments inside transaction
        $this->_db->delete('main_emp_schedule_exception', ['employee_id = ?' => $this->_employeeId]);
        $this->_db->delete('main_emp_schedule', ['employee_id = ?' => $this->_employeeId]);
    }

    protected function tearDown(): void
    {
        if ($this->_startedTransaction && $this->_db->getConnection()->inTransaction()) {
            $this->_db->rollBack();
        }
        parent::tearDown();
    }

    public function testCalculateCycleDayIndexRotatingAndPreAnchor(): void
    {
        $resolver = new Sentrifugo_Service_ScheduleResolver($this->_db);

        // Anchor 2026-01-01 (offset 0) => Day 1; 2026-01-06 => Day 6; 2026-01-07 => wraps to Day 1
        $this->assertSame(1, $resolver->calculateCycleDayIndex('ROTATING', 6, '2026-01-01', 0, '2026-01-01'));
        $this->assertSame(6, $resolver->calculateCycleDayIndex('ROTATING', 6, '2026-01-01', 0, '2026-01-06'));
        $this->assertSame(1, $resolver->calculateCycleDayIndex('ROTATING', 6, '2026-01-01', 0, '2026-01-07'));

        // Staggered crew offset +2 on 2026-01-01 => Day 3
        $this->assertSame(3, $resolver->calculateCycleDayIndex('ROTATING', 6, '2026-01-01', 2, '2026-01-01'));

        // Pre-anchor date 2025-12-31 (-1 day) => wraps to Day 6
        $this->assertSame(6, $resolver->calculateCycleDayIndex('ROTATING', 6, '2026-01-01', 0, '2025-12-31'));
    }

    public function testComputeShiftWindowHandlesOvernightCrossingMidnight(): void
    {
        $resolver = new Sentrifugo_Service_ScheduleResolver($this->_db);

        $day = $resolver->computeShiftWindow('2026-05-04', '09:00:00', '17:30:00', 0);
        $this->assertSame('2026-05-04 09:00:00', $day['start_at']);
        $this->assertSame('2026-05-04 17:30:00', $day['end_at']);

        $night = $resolver->computeShiftWindow('2026-05-04', '22:00:00', '06:00:00', 1);
        $this->assertSame('2026-05-04 22:00:00', $night['start_at']);
        $this->assertSame('2026-05-05 06:00:00', $night['end_at']);
    }

    public function testResolveEmployeeRangeWithEffectiveDatesStaggeredRotationAndExceptions(): void
    {
        $now = gmdate('Y-m-d H:i:s');

        // Phase 1: 2026-05-01..2026-05-03 on Weekly Mon-Fri
        $this->_db->insert('main_emp_schedule', [
            'employee_id'        => $this->_employeeId,
            'schedule_id'        => $this->_weeklyScheduleId,
            'cycle_start_offset' => 0,
            'start_date'         => '2026-05-01',
            'end_date'           => '2026-05-03',
            'isactive'           => 1,
            'createddate'        => $now,
        ]);

        // Phase 2: 2026-05-04..NULL on Rotating 6-day Night Crew with offset=2
        $this->_db->insert('main_emp_schedule', [
            'employee_id'        => $this->_employeeId,
            'schedule_id'        => $this->_rotatingScheduleId,
            'cycle_start_offset' => 2,
            'start_date'         => '2026-05-04',
            'end_date'           => null,
            'isactive'           => 1,
            'createddate'        => $now,
        ]);

        // Exception on Saturday 2026-05-02 (normally Rest Day) -> Compensatory Working Day
        $this->_db->insert('main_emp_schedule_exception', [
            'employee_id'    => $this->_employeeId,
            'exception_date' => '2026-05-02',
            'exception_type' => 'WORKING_DAY',
            'shift_id'       => $this->_shiftDayId,
            'reason'         => 'Weekend support',
            'isactive'       => 1,
            'createddate'    => $now,
        ]);

        // Exception on Monday 2026-05-04 -> Force Rest Day
        $this->_db->insert('main_emp_schedule_exception', [
            'employee_id'    => $this->_employeeId,
            'exception_date' => '2026-05-04',
            'exception_type' => 'REST_DAY',
            'shift_id'       => null,
            'reason'         => 'Compensatory off',
            'isactive'       => 1,
            'createddate'    => $now,
        ]);

        $resolver = new Sentrifugo_Service_ScheduleResolver($this->_db);
        $range    = $resolver->resolveEmployeeRange($this->_employeeId, '2026-05-01', '2026-05-05', false);

        // 2026-05-01 (Fri): Weekly Working Day
        $this->assertTrue($range['2026-05-01']['is_working_day']);
        $this->assertSame('SCHEDULE', $range['2026-05-01']['source']);
        $this->assertSame(480, $range['2026-05-01']['expected_minutes']);

        // 2026-05-02 (Sat): Exception WORKING_DAY overrides Rest Day
        $this->assertTrue($range['2026-05-02']['is_working_day']);
        $this->assertSame('EXCEPTION_WORKING_DAY', $range['2026-05-02']['source']);

        // 2026-05-03 (Sun): Weekly Rest Day
        $this->assertTrue($range['2026-05-03']['is_rest_day']);
        $this->assertTrue($resolver->isRestDay($this->_employeeId, '2026-05-03'));

        // 2026-05-04: Exception REST_DAY overrides Rotating schedule
        $this->assertTrue($range['2026-05-04']['is_rest_day']);
        $this->assertSame('EXCEPTION_REST', $range['2026-05-04']['source']);

        // 2026-05-05: Rotating overnight shift (days since 2026-01-01 = 124 + offset 2 = 126 => 126 % 6 = 0 => Day 1 Working Night)
        $this->assertTrue($range['2026-05-05']['is_working_day']);
        $this->assertSame(1, $range['2026-05-05']['day_index']);
        $this->assertSame('2026-05-05 22:00:00', $range['2026-05-05']['shifts'][0]['scheduled_start_at']);
        $this->assertSame('2026-05-06 06:00:00', $range['2026-05-05']['shifts'][0]['scheduled_end_at']);
    }

    public function testPassiveRestDaysForWeeklySchedule(): void
    {
        $resolver = new Sentrifugo_Service_ScheduleResolver($this->_db);
        $restDays = $resolver->getRestDaysForSchedule($this->_weeklyScheduleId);
        $this->assertSame([6, 7], $restDays);
    }

    public function testHolidayOverlayAppliesHighestPriorityEligibleWinner(): void
    {
        $now = gmdate('Y-m-d H:i:s');

        $this->_db->insert('main_emp_schedule', [
            'employee_id'        => $this->_employeeId,
            'schedule_id'        => $this->_weeklyScheduleId,
            'cycle_start_offset' => 0,
            'start_date'         => '2026-01-01',
            'end_date'           => null,
            'isactive'           => 1,
            'createddate'        => $now,
        ]);

        // Ensure Holiday lookup dependencies exist inside rolled-back tx
        $this->_db->insert('main_holiday_category', [
            'code'        => 'TST_HC_' . uniqid(),
            'name'        => 'Test Hol Cat ' . uniqid(),
            'isactive'    => 1,
            'createddate' => $now,
        ]);
        $hcId = (int) $this->_db->lastInsertId('main_holiday_category');

        $this->_db->insert('main_holiday_tag', [
            'code'        => 'TST_HT_' . uniqid(),
            'name'        => 'Test Hol Tag ' . uniqid(),
            'isactive'    => 1,
            'createddate' => $now,
        ]);
        $htId = (int) $this->_db->lastInsertId('main_holiday_tag');

        $this->_db->insert('main_holiday', [
            'name'        => 'Test Holiday ' . uniqid(),
            'category_id' => $hcId,
            'tag_id'      => $htId,
            'isactive'    => 1,
            'createddate' => $now,
        ]);
        $hId = (int) $this->_db->lastInsertId('main_holiday');

        $this->_db->insert('main_holiday_date', [
            'holiday_id'         => $hId,
            'start_date'         => '2026-06-15',
            'end_date'           => '2026-06-15',
            'duration_days'      => 1.00,
            'start_time'         => '00:00:00',
            'end_time'           => '23:59:59',
            'is_paid'            => 1,
            'is_mandatory'       => 1,
            'work_policy'        => 'OFF_DAY',
            'payroll_multiplier' => 2.00,
            'weekend_policy'     => 'FIXED_DATE',
            'priority'           => 10,
            'isactive'           => 1,
            'createddate'        => $now,
        ]);
        $hdId = (int) $this->_db->lastInsertId('main_holiday_date');

        $this->_db->insert('main_holiday_date_line', [
            'holiday_date_id' => $hdId,
            'sequence_no'     => 1,
            'effective_date'  => '2026-06-15',
            'isactive'        => 1,
            'createddate'     => $now,
        ]);

        // Stub HolidayEngine returning true for our test header
        $stubHolidayEngine = new class($hdId) {
            private int $targetHeaderId;
            public function __construct(int $id)
            {
                $this->targetHeaderId = $id;
            }
            public function evaluateEmployeeEligibility(int $empId, int $headerId): bool
            {
                return $headerId === $this->targetHeaderId;
            }
        };

        $resolver = new Sentrifugo_Service_ScheduleResolver($this->_db, $stubHolidayEngine);
        $day      = $resolver->resolveEmployeeDay($this->_employeeId, '2026-06-15', true);

        $this->assertNotNull($day['holiday']);
        $this->assertSame($hdId, $day['holiday']['holiday_date_id']);
        $this->assertSame('OFF_DAY', $day['holiday']['work_policy']);
        $this->assertSame(2.0, $day['holiday']['payroll_multiplier']);
    }
}
