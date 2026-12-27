<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PropertyRegisterImporter;
use App\Support\RegisterClients;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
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
                // The scheduler discards the console output, so the reason has to be in the log too. A query error
                // quotes the tenant's details, so only its code is kept.
                Log::warning('Property register import failed for a company.', [
                    'company_id' => $client['company_id'],
                    'error' => $exception instanceof QueryException
                        ? 'Database error ' . $exception->getCode()
                        : $exception->getMessage(),
                ]);
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
