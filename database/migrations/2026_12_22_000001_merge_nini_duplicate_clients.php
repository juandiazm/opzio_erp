<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NINI_CREATED_DESCRIPTION = 'Cliente creado automáticamente desde Nini P.O.S.%';

    private const UNTRANSFERRED_CLIENT_REFERENCES = [
        'client_documents' => 'client_id',
        'client_user_assocs' => 'client_id',
        'ia_conversations' => 'client_id',
        'jira_project_clients' => 'client_id',
        'license_notifications' => 'client_id',
        'outcomes' => 'client_id',
        'servers_projects' => 'client_id',
    ];

    public function up(): void
    {
        $this->assertRequiredSchema();

        DB::transaction(function (): void {
            $niniClients = DB::table('clients')
                ->where('description', 'LIKE', self::NINI_CREATED_DESCRIPTION)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'identification', 'description']);
            $mergePlan = [];

            foreach ($niniClients as $niniClient) {
                $rawNit = $this->extractNit($niniClient);
                $baseNit = $this->normalizeNit($rawNit);
                if ($baseNit === '') {
                    continue;
                }

                $originalClients = $this->findOriginalClients((int) $niniClient->id, $baseNit, $rawNit);
                if ($originalClients->count() > 1) {
                    throw new RuntimeException(
                        'Multiple existing clients match NINI duplicate client ID ' . $niniClient->id . '; no records were changed.'
                    );
                }

                if ($originalClients->count() === 1) {
                    $mergePlan[] = [
                        'duplicate_id' => (int) $niniClient->id,
                        'original_id' => (int) $originalClients->first()->id,
                    ];
                }
            }

            foreach ($mergePlan as $merge) {
                $this->assertNoUntransferredReferences($merge['duplicate_id']);
            }

            foreach ($mergePlan as $merge) {
                $duplicateId = $merge['duplicate_id'];
                $originalId = $merge['original_id'];

                $incomeCount = DB::table('incomes')
                    ->where('client_id', $duplicateId)
                    ->update(['client_id' => $originalId]);
                $licenseCount = DB::table('licenses')
                    ->where('client_id', $duplicateId)
                    ->update(['client_id' => $originalId]);

                if (DB::table('clients')->where('id', $duplicateId)->delete() !== 1) {
                    throw new RuntimeException('Could not delete merged NINI duplicate client ID ' . $duplicateId . '.');
                }

                Log::info('Merged a duplicate NINI client into the existing client.', [
                    'duplicate_client_id' => $duplicateId,
                    'original_client_id' => $originalId,
                    'incomes_transferred' => $incomeCount,
                    'licenses_transferred' => $licenseCount,
                ]);
            }
        });
    }

    private function assertRequiredSchema(): void
    {
        $requiredColumns = [
            'clients' => ['id', 'identification', 'identification_type', 'description'],
            'incomes' => ['client_id'],
            'licenses' => ['client_id'],
        ];

        foreach ($requiredColumns as $table => $columns) {
            if (!Schema::hasTable($table)) {
                throw new RuntimeException('Required table is missing for NINI duplicate-client migration: ' . $table . '.');
            }

            foreach ($columns as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    throw new RuntimeException('Required column is missing for NINI duplicate-client migration: ' . $table . '.' . $column . '.');
                }
            }
        }
    }

    private function findOriginalClients(int $duplicateId, string $baseNit, string $rawNit)
    {
        $rawDigits = preg_replace('/\D+/', '', trim($rawNit)) ?? '';
        $verificationDigit = $this->calculateNitVerificationDigit($baseNit);
        $identificationCandidates = [
            $baseNit,
            $rawDigits,
            $verificationDigit === null ? null : $baseNit . $verificationDigit,
        ];
        $identificationCandidates = array_values(array_unique(array_filter(
            $identificationCandidates,
            static function ($candidate) {
                return $candidate !== null && $candidate !== '';
            }
        )));

        $normalizedIdentification = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(identification, '.', ''), '-', ''), ' ', ''), '/', ''), ',', ''), CHAR(9), '')";
        $baseLength = \strlen($baseNit);

        return DB::table('clients')
            ->where('id', '<>', $duplicateId)
            ->where(function ($query) use ($normalizedIdentification, $identificationCandidates, $baseNit, $baseLength) {
                $query->whereIn(DB::raw($normalizedIdentification), $identificationCandidates);

                if ($baseLength >= 8 && $baseLength <= 9) {
                    $query->orWhere(function ($query) use ($normalizedIdentification, $baseNit, $baseLength) {
                        $query->where('identification_type', 0)
                            ->whereRaw('LENGTH(' . $normalizedIdentification . ') = ?', [$baseLength + 1])
                            ->whereRaw('SUBSTR(' . $normalizedIdentification . ', 1, ?) = ?', [$baseLength, $baseNit]);
                    });
                }
            })
            ->where(function ($query) {
                $query->whereNull('description')
                    ->orWhere('description', 'NOT LIKE', self::NINI_CREATED_DESCRIPTION);
            })
            ->lockForUpdate()
            ->get(['id']);
    }

    private function assertNoUntransferredReferences(int $duplicateId): void
    {
        foreach (self::UNTRANSFERRED_CLIENT_REFERENCES as $table => $column) {
            if (Schema::hasTable($table) &&
                Schema::hasColumn($table, $column) &&
                DB::table($table)->where($column, $duplicateId)->exists()) {
                throw new RuntimeException(
                    'NINI duplicate client ID ' . $duplicateId . ' has untransferred references in ' . $table . '.'
                );
            }
        }

        if (Schema::hasTable('contracts') && Schema::hasColumn('contracts', 'contractable_id')) {
            $contracts = DB::table('contracts')->where('contractable_id', $duplicateId);

            if (Schema::hasColumn('contracts', 'contractable_type')) {
                $contracts->whereIn('contractable_type', [
                    \App\Models\client::class,
                    'App\Models\Client',
                    'client',
                ]);
            }

            if ($contracts->exists()) {
                throw new RuntimeException(
                    'NINI duplicate client ID ' . $duplicateId . ' has untransferred contract references.'
                );
            }
        }
    }

    private function extractNit(object $niniClient): string
    {
        $description = (string) $niniClient->description;
        if (preg_match('/NIT:\s*(.+)$/u', $description, $matches) === 1) {
            return trim($matches[1]);
        }

        return (string) $niniClient->identification;
    }

    private function normalizeNit(string $nit): string
    {
        $nit = trim($nit);
        $digits = preg_replace('/\D+/', '', $nit) ?? '';

        if ($digits === '') {
            return '';
        }

        if (preg_match('/-\s*\d\s*$/', $nit) === 1 || \strlen($digits) === 10) {
            return substr($digits, 0, -1);
        }

        return $digits;
    }

    private function calculateNitVerificationDigit(string $nit): ?string
    {
        if ($nit === '' || preg_match('/^\d+$/', $nit) !== 1) {
            return null;
        }

        $weights = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];
        $digits = str_split(strrev($nit));

        if (\count($digits) > \count($weights)) {
            return null;
        }

        $sum = 0;
        foreach ($digits as $position => $digit) {
            $sum += (int) $digit * $weights[$position];
        }

        $remainder = $sum % 11;
        return (string) ($remainder < 2 ? $remainder : 11 - $remainder);
    }

    public function down(): void
    {
        throw new LogicException('This migration deletes duplicate client rows and cannot be reversed without restoring a backup.');
    }
};
