<?php

namespace App\Console\Commands;

use App\Domains\Reservations\Actions\ExpireReservationHolds as ExpireHolds;
use Illuminate\Console\Command;

final class ExpireReservationHolds extends Command
{
    protected $signature = 'vanora:reservations-expire';

    protected $description = 'Release expired operational reservation holds.';

    public function handle(ExpireHolds $action): int
    {
        $this->components->info('Expired '.$action->handle().' reservation rows.');

        return self::SUCCESS;
    }
}
