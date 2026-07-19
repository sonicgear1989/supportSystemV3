<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateActiveCase = DB::table('job_case_links')
            ->join('job_sheets', 'job_sheets.id', '=', 'job_case_links.job_sheet_id')
            ->whereNull('job_case_links.unlinked_at')
            ->whereIn('job_sheets.status', ['D', 'P'])
            ->groupBy('job_case_links.case_record_id')
            ->havingRaw('COUNT(*) > 1')
            ->value('job_case_links.case_record_id');

        if ($duplicateActiveCase !== null) {
            throw new RuntimeException(
                "Cannot add the one-active-job guard: case record {$duplicateActiveCase} has multiple active job links. Resolve the links before migrating."
            );
        }

        $duplicateDefaultCustomer = DB::table('contacts')
            ->where('is_default', true)
            ->whereNull('deleted_at')
            ->groupBy('customer_id')
            ->havingRaw('COUNT(*) > 1')
            ->value('customer_id');

        if ($duplicateDefaultCustomer !== null) {
            throw new RuntimeException(
                "Cannot add the one-default-contact guard: customer {$duplicateDefaultCustomer} has multiple default contacts. Resolve them before migrating."
            );
        }

        Schema::table('job_case_links', function (Blueprint $table): void {
            // Nullable unique sentinels are portable across MySQL and SQLite.
            $table->unsignedBigInteger('active_case_record_id')->nullable()->unique()->after('case_record_id');
            $table->foreign('active_case_record_id')->references('id')->on('case_records')->restrictOnDelete();
        });

        Schema::table('contacts', function (Blueprint $table): void {
            $table->unsignedBigInteger('default_customer_id')->nullable()->unique()->after('customer_id');
            $table->foreign('default_customer_id')->references('id')->on('customers')->cascadeOnDelete();
        });

        Schema::table('case_followers', function (Blueprint $table): void {
            $table->timestamp('last_seen_at')->nullable()->after('followed_by')->index();
        });

        DB::table('job_case_links')
            ->whereNull('unlinked_at')
            ->whereExists(function ($jobs): void {
                $jobs->selectRaw('1')
                    ->from('job_sheets')
                    ->whereColumn('job_sheets.id', 'job_case_links.job_sheet_id')
                    ->whereIn('job_sheets.status', ['D', 'P']);
            })
            ->update(['active_case_record_id' => DB::raw('case_record_id')]);

        DB::table('contacts')
            ->where('is_default', true)
            ->whereNull('deleted_at')
            ->update(['default_customer_id' => DB::raw('customer_id')]);

        $this->createSentinelGuards();
        $this->createAuditGuards();
    }

    public function down(): void
    {
        $this->dropAuditGuards();
        $this->dropSentinelGuards();

        Schema::table('case_followers', function (Blueprint $table): void {
            $table->dropColumn('last_seen_at');
        });

        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropForeign(['default_customer_id']);
            $table->dropUnique(['default_customer_id']);
            $table->dropColumn('default_customer_id');
        });

        Schema::table('job_case_links', function (Blueprint $table): void {
            $table->dropForeign(['active_case_record_id']);
            $table->dropUnique(['active_case_record_id']);
            $table->dropColumn('active_case_record_id');
        });
    }

    private function createAuditGuards(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER audit_logs_prevent_update BEFORE UPDATE ON audit_logs BEGIN SELECT RAISE(ABORT, 'Audit logs are append-only.'); END");
            DB::unprepared("CREATE TRIGGER audit_logs_prevent_delete BEFORE DELETE ON audit_logs BEGIN SELECT RAISE(ABORT, 'Audit logs are append-only.'); END");

            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER audit_logs_prevent_update BEFORE UPDATE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit logs are append-only.'");
            DB::unprepared("CREATE TRIGGER audit_logs_prevent_delete BEFORE DELETE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit logs are append-only.'");
        }
    }

    private function createSentinelGuards(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER job_case_links_set_active_after_insert
                AFTER INSERT ON job_case_links
                BEGIN
                    UPDATE job_case_links
                    SET active_case_record_id = CASE
                        WHEN NEW.unlinked_at IS NULL AND EXISTS (
                            SELECT 1 FROM job_sheets
                            WHERE id = NEW.job_sheet_id AND status IN ('D', 'P')
                        ) THEN NEW.case_record_id
                        ELSE NULL
                    END
                    WHERE id = NEW.id;
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER job_case_links_set_active_after_update
                AFTER UPDATE OF job_sheet_id, case_record_id, active_case_record_id, unlinked_at ON job_case_links
                BEGIN
                    UPDATE job_case_links
                    SET active_case_record_id = CASE
                        WHEN NEW.unlinked_at IS NULL AND EXISTS (
                            SELECT 1 FROM job_sheets
                            WHERE id = NEW.job_sheet_id AND status IN ('D', 'P')
                        ) THEN NEW.case_record_id
                        ELSE NULL
                    END
                    WHERE id = NEW.id;
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER contacts_set_default_after_insert
                AFTER INSERT ON contacts
                BEGIN
                    UPDATE contacts
                    SET default_customer_id = CASE
                        WHEN NEW.is_default = 1 AND NEW.deleted_at IS NULL THEN NEW.customer_id
                        ELSE NULL
                    END
                    WHERE id = NEW.id;
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER job_sheets_refresh_active_links_after_status_update
                AFTER UPDATE OF status ON job_sheets
                BEGIN
                    UPDATE job_case_links
                    SET active_case_record_id = CASE
                        WHEN NEW.status IN ('D', 'P') AND unlinked_at IS NULL THEN case_record_id
                        ELSE NULL
                    END
                    WHERE job_sheet_id = NEW.id;
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER contacts_set_default_after_update
                AFTER UPDATE OF customer_id, default_customer_id, is_default, deleted_at ON contacts
                BEGIN
                    UPDATE contacts
                    SET default_customer_id = CASE
                        WHEN NEW.is_default = 1 AND NEW.deleted_at IS NULL THEN NEW.customer_id
                        ELSE NULL
                    END
                    WHERE id = NEW.id;
                END
            SQL);

            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER job_case_links_set_active_before_insert
                BEFORE INSERT ON job_case_links FOR EACH ROW
                SET NEW.active_case_record_id = IF(
                    NEW.unlinked_at IS NULL AND EXISTS (
                        SELECT 1 FROM job_sheets
                        WHERE id = NEW.job_sheet_id AND status IN ('D', 'P')
                    ),
                    NEW.case_record_id,
                    NULL
                )
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER job_case_links_set_active_before_update
                BEFORE UPDATE ON job_case_links FOR EACH ROW
                SET NEW.active_case_record_id = IF(
                    NEW.unlinked_at IS NULL AND EXISTS (
                        SELECT 1 FROM job_sheets
                        WHERE id = NEW.job_sheet_id AND status IN ('D', 'P')
                    ),
                    NEW.case_record_id,
                    NULL
                )
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER contacts_set_default_before_insert
                BEFORE INSERT ON contacts FOR EACH ROW
                SET NEW.default_customer_id = IF(
                    NEW.is_default = 1 AND NEW.deleted_at IS NULL,
                    NEW.customer_id,
                    NULL
                )
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER job_sheets_refresh_active_links_after_status_update
                AFTER UPDATE ON job_sheets FOR EACH ROW
                UPDATE job_case_links
                SET active_case_record_id = IF(
                    NEW.status IN ('D', 'P') AND unlinked_at IS NULL,
                    case_record_id,
                    NULL
                )
                WHERE job_sheet_id = NEW.id AND NOT (OLD.status <=> NEW.status)
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER contacts_set_default_before_update
                BEFORE UPDATE ON contacts FOR EACH ROW
                SET NEW.default_customer_id = IF(
                    NEW.is_default = 1 AND NEW.deleted_at IS NULL,
                    NEW.customer_id,
                    NULL
                )
            SQL);
        }
    }

    private function dropSentinelGuards(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach ([
                'job_case_links_set_active_after_insert',
                'job_case_links_set_active_after_update',
                'contacts_set_default_after_insert',
                'contacts_set_default_after_update',
                'job_sheets_refresh_active_links_after_status_update',
            ] as $trigger) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            }

            return;
        }

        if (DB::getDriverName() === 'mysql') {
            foreach ([
                'job_case_links_set_active_before_insert',
                'job_case_links_set_active_before_update',
                'contacts_set_default_before_insert',
                'contacts_set_default_before_update',
                'job_sheets_refresh_active_links_after_status_update',
            ] as $trigger) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            }
        }
    }

    private function dropAuditGuards(): void
    {
        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_prevent_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_prevent_delete');
        }
    }
};
