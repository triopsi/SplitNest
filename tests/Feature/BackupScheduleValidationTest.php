<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Income;
use App\Models\Participant;
use App\Models\User;
use App\Services\HouseholdBackup;
use App\Services\SettlementCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/** Checksummed backups must also contain valid schedules before replacing any household data. */
class BackupScheduleValidationTest extends TestCase
{
    use RefreshDatabase;

    /** Export valid records, change one schedule with a valid checksum and attempt to restore over newer live data.
     * Expects a file validation error and every durable table to remain byte-for-byte unchanged.
     */
    #[DataProvider('invalidSchedules')]
    public function test_invalid_schedules_are_rejected_before_replacing_live_data(string $table, array $changes): void
    {
        $person = Participant::create(['name' => 'Original participant']);
        User::factory()->create(['is_admin' => true]);
        Expense::create(['name' => 'Annual insurance', 'payer_id' => $person->id, 'amount_cents' => 60000, 'start_month' => '2027-01', 'interval_months' => 12, 'monthly_distribution' => true, 'split_mode' => 'personal', 'shares' => [['participant_id' => $person->id]]]);
        Income::create(['name' => 'Income', 'participant_id' => $person->id, 'amount_cents' => 1000, 'start_month' => '2027-01', 'interval_months' => 1]);
        $path = tempnam(sys_get_temp_dir(), 'invalid-schedule-');
        try {
            app(HouseholdBackup::class)->exportToZip($path);
            $zip = new ZipArchive;
            $zip->open($path);
            $rows = json_decode($zip->getFromName($table.'.json'), true);
            $rows[0] = [...$rows[0], ...$changes];
            $json = json_encode($rows, JSON_THROW_ON_ERROR);
            $manifest = json_decode($zip->getFromName('manifest.json'), true);
            $manifest['checksums'][$table] = hash('sha256', $json);
            $zip->addFromString($table.'.json', $json);
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
            $zip->close();
            $person->update(['name' => 'New live participant']);
            $expected = [];
            foreach (HouseholdBackup::TABLES as $name) {
                $expected[$name] = DB::table($name)->orderBy($name === 'settings' ? 'key' : 'id')->get()->map(fn (object $row): array => (array) $row)->all();
            }

            try {
                app(HouseholdBackup::class)->importFromZip($path);
                $this->fail('Invalid schedule accepted');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('file', $exception->errors());
            }

            foreach ($expected as $name => $rows) {
                $this->assertSame($rows, DB::table($name)->orderBy($name === 'settings' ? 'key' : 'id')->get()->map(fn (object $row): array => (array) $row)->all(), $name.' changed during a rejected restore');
            }
        } finally {
            unlink($path);
        }
    }

    /** Apply schedule boundary failures to both income and expense datasets independently.
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function invalidSchedules(): array
    {
        $cases = [];
        foreach (['incomes', 'expenses'] as $table) {
            foreach ([
                'empty name' => ['name' => ''],
                'negative amount' => ['amount_cents' => -1],
                'excessive amount' => ['amount_cents' => 1000000000],
                'invalid first month' => ['start_month' => '2027-13'],
                'missing first month' => ['start_month' => null],
                'end before start' => ['end_month' => '2026-12'],
                'invalid last month' => ['end_month' => '2027-00'],
                'unsupported interval' => ['interval_months' => 2],
            ] as $name => $changes) {
                $cases[$table.' '.$name] = [$table, $changes];
            }
        }

        return $cases;
    }

    /** Round-trip legitimate schedule limits through the same importer that rejects malformed schedules.
     * Expects original amounts, intervals and the calculated monthly settlement to remain unchanged.
     */
    #[DataProvider('validScheduleBoundaries')]
    public function test_valid_schedule_boundaries_remain_restorable(int $amount, int $interval, ?string $endMonth): void
    {
        $person = Participant::create(['name' => 'Alex']);
        User::factory()->create(['is_admin' => true]);
        Expense::create(['name' => 'Cost', 'payer_id' => $person->id, 'amount_cents' => $amount, 'start_month' => '2027-01', 'end_month' => $endMonth, 'interval_months' => $interval, 'monthly_distribution' => $interval > 1, 'split_mode' => 'personal', 'shares' => [['participant_id' => $person->id]]]);
        Income::create(['name' => 'Receipt', 'participant_id' => $person->id, 'amount_cents' => $amount, 'start_month' => '2027-01', 'end_month' => $endMonth, 'interval_months' => $interval]);
        $expected = app(SettlementCalculator::class)->calculate('2027-01');
        $path = tempnam(sys_get_temp_dir(), 'valid-schedule-');
        try {
            app(HouseholdBackup::class)->exportToZip($path);

            app(HouseholdBackup::class)->importFromZip($path);

            $this->assertSame($expected, app(SettlementCalculator::class)->calculate('2027-01'));
            $this->assertSame($amount, Expense::sole()->amount_cents);
            $this->assertSame($interval, Income::sole()->interval_months);
        } finally {
            unlink($path);
        }
    }

    /** Keep supported zero, maximum and fractional-monthly schedules accepted by backup validation.
     * @return array<string, array{int, int, string|null}>
     */
    public static function validScheduleBoundaries(): array
    {
        return ['free one-off' => [0, 0, '2027-01'], 'maximum annual' => [999999999, 12, null], 'four-monthly cents' => [499, 4, '2027-12']];
    }
}
