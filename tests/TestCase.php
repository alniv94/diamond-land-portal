<?php

namespace Tests;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\DataPrivacyAcceptance;
use App\Models\Unit;
use App\Models\UnitOwner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Portal tests require an isolated in-memory SQLite database.');
        }
        $this->withoutVite();
        config(['audit.console' => true]);
        foreach (config('shared-schema') as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($name, $columns): void {
                foreach ($columns as $column => $type) {
                    if ($column === 'id') {
                        if ($name === 'notifications') {
                            $table->string('id')->primary();
                        } else {
                            $table->id();
                        }

                        continue;
                    }
                    $field = match (true) {
                        str_contains($type, 'decimal') => $table->decimal($column, 15, 2),
                        str_contains($type, 'int') => $table->bigInteger($column),
                        $type === 'timestamp', $type === 'datetime' => $table->timestamp($column),
                        $type === 'date' => $table->date($column),
                        default => $table->text($column),
                    };
                    $field->nullable();
                }
            });
        }
        $this->artisan('migrate', ['--path' => 'database/migrations/portal', '--force' => true])->assertSuccessful();
    }

    protected function signIn(UnitOwner $owner, bool $privacy = true, bool $passwordChanged = true): static
    {
        if ($passwordChanged) {
            $owner->recordPasswordChange();
        }
        if ($privacy) {
            DataPrivacyAcceptance::create(['unit_owner_id' => $owner->id, 'agreement_version' => '1.0', 'accepted_at' => now(), 'session_identifier' => str_repeat('a', 64)]);
        }
        $this->withSession(['owner.password_hash' => $owner->password, 'owner.started_at' => now()->timestamp, 'owner.last_active' => now()->timestamp]);

        return $this->actingAs($owner, 'owner');
    }

    /** @param class-string<Model> $model
     * @param array<string, mixed> $attributes */
    protected function record(string $model, array $attributes): Model
    {
        return $model::withoutEvents(fn () => $model::forceCreate($attributes));
    }

    protected function bill(UnitOwner $owner, Unit $unit, array $attributes = [], string $start = '2026-11-01'): Billing
    {
        $period = $this->record(BillingPeriod::class, ['name' => 'Test period', 'start_date' => $start, 'end_date' => substr($start, 0, 8).'28', 'due_date' => '2026-11-30']);

        return $this->record(Billing::class, array_merge(['unit_id' => $unit->id, 'unit_owner_id' => $owner->id, 'billing_period_id' => $period->id, 'billing_number' => fake()->unique()->bothify('BILL-####'), 'total_amount' => '1000.00', 'paid_amount' => '200.00', 'adjusted_amount' => '100.00', 'balance_amount' => '700.00', 'status' => 'PARTIAL', 'due_date' => '2026-11-30', 'generated_at' => $start], $attributes));
    }
}
