<?php

namespace App\Console\Commands;

use App\Models\UnitOwner;
use App\Services\OwnerAccountService;
use Illuminate\Console\Command;

class InviteOwner extends Command
{
    protected $signature = 'owner-portal:invite {owner : Staff-provisioned ownership record ID}';

    protected $description = 'Queue a signed single-use owner activation email on the owner-portal queue';

    public function handle(OwnerAccountService $accounts): int
    {
        $owner = UnitOwner::find($this->argument('owner'));
        if (! $owner?->isActive()) {
            $this->error('An active, non-system owner is required.');

            return self::FAILURE;
        }
        $accounts->issue($owner, true);
        $this->info('Activation email queued on owner-portal.');

        return self::SUCCESS;
    }
}
