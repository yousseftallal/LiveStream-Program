<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MARKER_TABLE = 'phase_schema_baselines';

    private const BASELINE_KEY = 'phase_01_mysql';

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('The Phase 01 baseline requires MySQL 8.0.16+; SQLite is not a compatible schema target.');
        }

        $sqlPath = base_path('../database/schema/mysql.sql');

        if (! is_file($sqlPath)) {
            throw new RuntimeException('The canonical Phase 01 SQL file is missing: '.$sqlPath);
        }

        $sql = file_get_contents($sqlPath);

        if ($sql === false) {
            throw new RuntimeException('The canonical Phase 01 SQL file could not be read.');
        }

        $tableNames = $this->tableNames($sql);

        if (count($tableNames) !== 96) {
            throw new RuntimeException('The canonical Phase 01 schema must contain 96 baseline tables; found '.count($tableNames).'.');
        }
        $existingTables = DB::select(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?',
            ['BASE TABLE'],
        );
        $existingNames = array_map(static fn (object $row): string => $row->TABLE_NAME, $existingTables);
        $hasAnyBaselineTable = array_intersect($tableNames, $existingNames) !== [];
        $adopting = in_array('users', $existingNames, true);

        if ($hasAnyBaselineTable && ! $adopting) {
            throw new RuntimeException('A partial Phase 01 schema was found. Restore it to a known state before running migrations.');
        }

        if ($adopting) {
            $missing = array_values(array_diff($tableNames, $existingNames));

            if ($missing !== []) {
                throw new RuntimeException('The existing Phase 01 database is incomplete. Missing tables: '.implode(', ', $missing));
            }

            $foreignKeyCount = (int) DB::scalar('SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');

            if ($foreignKeyCount < 168) {
                throw new RuntimeException('The existing Phase 01 database is missing expected foreign-key constraints. Found '.$foreignKeyCount.'; at least 168 are required.');
            }

            $this->ensureLedgerTriggers($sql);
        } else {
            try {
                $this->executeSqlFile($sql);
            } catch (Throwable $exception) {
                $this->dropLedgerTriggers();
                $this->dropTables(array_reverse($tableNames));

                throw $exception;
            }
        }

        Schema::create(self::MARKER_TABLE, function (Blueprint $table): void {
            $table->string('baseline_key', 64)->primary();
            $table->boolean('adopted_existing_schema');
            $table->timestampTz('applied_at', 6);
        });

        DB::table(self::MARKER_TABLE)->insert([
            'baseline_key' => self::BASELINE_KEY,
            'adopted_existing_schema' => $adopting,
            'applied_at' => now('UTC'),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::MARKER_TABLE)) {
            return;
        }

        $baseline = DB::table(self::MARKER_TABLE)->where('baseline_key', self::BASELINE_KEY)->first();

        if ($baseline === null) {
            Schema::dropIfExists(self::MARKER_TABLE);

            return;
        }

        if (! $baseline->adopted_existing_schema) {
            $sql = file_get_contents(base_path('../database/schema/mysql.sql'));
            $this->dropLedgerTriggers();
            $this->dropTables(array_reverse($this->tableNames($sql)));
        }

        Schema::dropIfExists(self::MARKER_TABLE);
    }

    /** @return list<string> */
    private function tableNames(string $sql): array
    {
        preg_match_all('/^CREATE TABLE\s+`?([a-zA-Z0-9_]+)`?\s*\(/m', $sql, $matches);

        return $matches[1];
    }

    private function executeSqlFile(string $sql): void
    {
        $delimiter = ';';
        $buffer = '';

        foreach (preg_split('/\R/', $sql) as $line) {
            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $match) === 1) {
                $delimiter = $match[1];

                continue;
            }

            $buffer .= $line."\n";

            while (($position = strpos($buffer, $delimiter)) !== false) {
                $statement = trim(substr($buffer, 0, $position));
                $buffer = substr($buffer, $position + strlen($delimiter));

                if ($statement !== '' && ! preg_match('/^SET\s+(NAMES|TIME_ZONE)\b/i', $statement)) {
                    DB::unprepared($statement);
                }
            }
        }

        if (trim($buffer) !== '') {
            throw new RuntimeException('The Phase 01 SQL file ended with an incomplete statement.');
        }
    }

    private function ensureLedgerTriggers(string $sql): void
    {
        $requiredTriggerCount = (int) DB::scalar("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN ('wallet_ledger_entries_no_update', 'wallet_ledger_entries_no_delete')");

        if ($requiredTriggerCount === 2) {
            return;
        }

        preg_match_all('/CREATE TRIGGER\s+.*?END\$\$/si', $sql, $matches);

        foreach ($matches[0] as $trigger) {
            $trigger = preg_replace('/\$\$$/', '', trim($trigger));
            $name = preg_match('/CREATE TRIGGER\s+`?([a-zA-Z0-9_]+)`?/i', $trigger, $triggerMatch) === 1 ? $triggerMatch[1] : null;

            if ($name !== null && (int) DB::scalar('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?', [$name]) === 0) {
                DB::unprepared($trigger);
            }
        }

        $remainingTriggerCount = (int) DB::scalar("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN ('wallet_ledger_entries_no_update', 'wallet_ledger_entries_no_delete')");

        if ($remainingTriggerCount !== 2) {
            throw new RuntimeException('The Phase 01 append-only wallet ledger triggers could not be installed or verified.');
        }
    }

    private function dropLedgerTriggers(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS wallet_ledger_entries_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS wallet_ledger_entries_no_delete');
    }

    /** @param list<string> $tableNames */
    private function dropTables(array $tableNames): void
    {
        foreach ($tableNames as $tableName) {
            DB::unprepared('DROP TABLE IF EXISTS `'.$tableName.'`');
        }
    }
};
