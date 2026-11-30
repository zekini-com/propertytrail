<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PropertyRegisterImporter;
use App\Support\RegisterClients;
use Illuminate\Console\Command;
use Throwable;

final class ImportPropertyRegister extends Command
{
    protected $signature = 'register:import';

    protected $description = "Pull each owning company's property register from Fleet Accounting and link it to our structure.";

    public function handle(PropertyRegisterImporter $importer): int
    {
        $failed = 0;

        foreach (RegisterClients::all() as $client) {
            try {
                $counts = $importer->import($client);
                $this->info('Company ' . $client['company_id'] . ': ' . json_encode($counts));
            } catch (Throwable $exception) {
                // The message only: never the credentials.
                $this->error('Company ' . $client['company_id'] . ': ' . $exception->getMessage());
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
