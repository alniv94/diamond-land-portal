<?php

namespace Tests\Feature;

use App\Models\BillingItem;
use App\Models\Collection;
use App\Models\DisconnectionNotice;
use App\Models\NonMeteredCharge;
use App\Models\PaymentAllocation;
use App\Models\UnitOwner;
use Database\Factories\UnitFactory;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerBillingTest extends TestCase
{
    public function test_billing_dashboard_search_and_payment_history_exclude_previous_owners_and_other_units(): void
    {
        $owner = UnitOwner::factory()->create();
        $other = UnitOwner::factory()->create(['email' => $owner->email]);
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $otherUnit = UnitFactory::new()->ownedBy($other)->create();
        $own = $this->bill($owner, $unit, ['billing_number' => 'OWN-001']);
        $previous = $this->bill($other, $unit, ['billing_number' => 'PREVIOUS-SECRET', 'balance_amount' => 9000]);
        $unlinked = $this->bill($owner, $otherUnit);
        $this->signIn($owner);
        $this->get('/billings')->assertInertia(fn (Assert $p) => $p->has('data.billings.data', 1)->where('data.billings.data.0.id', $own->id));
        $this->get('/billings/'.$previous->id)->assertForbidden();
        $this->get('/billings/'.$unlinked->id)->assertForbidden();
        $this->get('/units/'.$otherUnit->id)->assertForbidden();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('data.outstanding', 700)->where('data.unit_count', 1));
        $this->get('/search?q='.$own->id)->assertInertia(fn (Assert $p) => $p->has('data.billings', 1)->where('data.billings.0.id', $own->id));
        $this->get('/search?q='.$previous->id)->assertInertia(fn (Assert $p) => $p->has('data.billings', 0));
        $this->get('/search?q='.$unlinked->id)->assertInertia(fn (Assert $p) => $p->has('data.billings', 0));
        $this->get('/search?q=SECRET')->assertInertia(fn (Assert $p) => $p->has('data.billings', 0));
        $payment = $this->record(Collection::class, ['unit_owner_id' => $owner->id, 'unit_id' => $unit->id, 'status' => 'PAID', 'is_reversal' => false, 'amount' => 200, 'payment_method' => 'CASH', 'processed_at' => now()]);
        $this->record(PaymentAllocation::class, ['collection_id' => $payment->id, 'billing_id' => $own->id, 'paid_amount' => 200]);
        $this->record(PaymentAllocation::class, ['collection_id' => $payment->id, 'billing_id' => $previous->id, 'paid_amount' => 900]);
        $this->record(PaymentAllocation::class, ['collection_id' => $payment->id, 'billing_id' => $unlinked->id, 'paid_amount' => 900]);
        $this->record(Collection::class, ['unit_owner_id' => $other->id, 'unit_id' => $unit->id, 'status' => 'PAID', 'amount' => 9000]);
        $this->get('/payments')->assertInertia(fn (Assert $p) => $p->has('data.payments.data', 1)->has('data.payments.data.0.allocations', 1)->where('data.payments.data.0.allocations.0.billing_id', $own->id));
    }

    public function test_generated_unit_notices_only_appear_when_all_bills_belong_to_the_owner(): void
    {
        $owner = UnitOwner::factory()->create();
        $other = UnitOwner::factory()->create();
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $ownBill = $this->bill($owner, $unit);
        $previousBill = $this->bill($other, $unit);
        $this->record(DisconnectionNotice::class, ['unit_id' => $unit->id, 'overdue_billing_ids' => [$ownBill->id], 'reference_number' => 'OWN-NOTICE', 'status' => 'GENERATED']);
        $this->record(DisconnectionNotice::class, ['unit_id' => $unit->id, 'overdue_billing_ids' => [$ownBill->id, $previousBill->id], 'reference_number' => 'MIXED-PRIVATE', 'status' => 'SENT']);
        $this->signIn($owner);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('data.notices', 1)->where('data.notices.0.reference_number', 'OWN-NOTICE'));
    }

    public function test_billing_components_read_amounts_from_normalized_charge_sources(): void
    {
        $owner = UnitOwner::factory()->create();
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $billing = $this->bill($owner, $unit);
        $source = $this->record(NonMeteredCharge::class, ['total_amount' => '1000.00']);
        $this->record(BillingItem::class, ['billing_id' => $billing->id, 'non_metered_charge_id' => $source->id, 'description' => 'Water', 'paid_amount' => '200.00', 'remaining_amount' => '800.00']);
        $this->signIn($owner);
        $this->get('/billings/'.$billing->id)->assertInertia(fn (Assert $p) => $p->where('data.components.0.total_amount', 1000)->where('data.components.0.label', 'Water'));
    }

    public function test_statement_reconciles_current_balances_excludes_cancelled_and_previous_owner_bills_and_downloads_pdf(): void
    {
        $this->freezeTime();
        $owner = UnitOwner::factory()->create();
        $other = UnitOwner::factory()->create();
        $unit = UnitFactory::new()->ownedBy($owner)->create(['name' => 'Unit 11']);
        $this->bill($owner, $unit, ['balance_amount' => 300, 'total_amount' => 300, 'paid_amount' => 0, 'adjusted_amount' => 0], '2026-10-01');
        $this->bill($owner, $unit);
        $this->bill($owner, $unit, ['status' => 'CANCELLED', 'balance_amount' => 9000]);
        $this->bill($other, $unit, ['balance_amount' => 9000]);
        $this->signIn($owner);
        $this->get('/statements?unit_id='.$unit->id.'&from=2026-11-01&to=2026-11-30')->assertInertia(fn (Assert $p) => $p->where('data.snapshot.opening_balance', '300.00')->where('data.snapshot.charges', '1000.00')->where('data.snapshot.payments', '200.00')->where('data.snapshot.adjustments', '100.00')->where('data.snapshot.closing_balance', '1000.00')->where('data.snapshot.reconciled', true));
        $url = URL::temporarySignedRoute('statements.pdf', now()->addMinutes(15), ['unit' => $unit->id, 'from' => '2026-11-01', 'to' => '2026-11-30']);
        $this->get($url)->assertOk()->assertDownload('SOA-unit-11-2026-11-01-2026-11-30.pdf')->assertHeader('Content-Type', 'application/pdf');
        $otherUnit = UnitFactory::new()->ownedBy($other)->create();
        $foreignUrl = URL::temporarySignedRoute('statements.pdf', now()->addMinutes(15), ['unit' => $otherUnit->id, 'from' => '2026-11-01', 'to' => '2026-11-30']);
        $this->get($foreignUrl)->assertForbidden();
        $this->get('/statements/'.$unit->id.'/pdf?from=2026-11-01&to=2026-11-30')->assertForbidden();
        $this->post('/logout');
        $this->get($url)->assertRedirect('/login');
    }

    public function test_detaching_an_ownership_link_immediately_removes_billing_visibility(): void
    {
        $owner = UnitOwner::factory()->create();
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $bill = $this->bill($owner, $unit);
        $this->signIn($owner);
        $owner->units()->detach($unit->id);
        $this->get('/billings/'.$bill->id)->assertForbidden();
        $this->get('/units')->assertInertia(fn (Assert $p) => $p->has('data.units.data', 0));
    }
}
