<?php

namespace App\Providers;

use App\Models\Budget;
use App\Models\Department;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportEvidence;
use App\Models\ExpenseRequest;
use App\Models\IssuedInvoice;
use App\Models\IssuedInvoiceEvidence;
use App\Models\Payment;
use App\Models\Region;
use App\Models\Role;
use App\Models\Settlement;
use App\Models\State;
use App\Models\User;
use App\Support\AppMode;
use App\Support\Brand;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! AppMode::cuentas()) {
            Brand::apply();
        }
        View::composer('pdf.*', fn ($view) => $view->with('brand', Brand::current()));
        $this->configureMorphMap();
        $this->configureAuthorization();
        $this->configureDefaults();
    }

    /**
     * Status-gated workflow abilities always defer to their policy so that
     * even users with system.bypass_all cannot skip status checks (e.g.
     * approving a request that is in settlement_pending). All other abilities
     * still resolve to true for users with system.bypass_all.
     */
    protected function configureAuthorization(): void
    {
        $statusGated = [
            'update',
            'cancel',
            'recordPayment',
            'submitExpenseReport',
            'reviewExpenseReport',
            'recordSettlementLiquidation',
            'closeSettlement',
            'addSubmissionAttachments',
            'deleteSubmissionAttachment',
            'approveApproval',
            'rejectApproval',
            'approve',
            'reject',
            'rebuildWorkflow',
        ];

        Gate::before(function (?User $user, string $ability) use ($statusGated): ?bool {
            if ($user === null) {
                return null;
            }

            if (! $user->hasPermission(User::PERMISSION_BYPASS_ALL)) {
                return null;
            }

            if (in_array($ability, $statusGated, true)) {
                return null;
            }

            return true;
        });
    }

    /**
     * Canonical morph keys for polymorphic columns (data-dictionary-stage2).
     */
    protected function configureMorphMap(): void
    {
        Relation::enforceMorphMap([
            'budget' => Budget::class,
            'region' => Region::class,
            'state' => State::class,
            'user' => User::class,
            'role' => Role::class,
            'department' => Department::class,
            'expense_request' => ExpenseRequest::class,
            'expense_report' => ExpenseReport::class,
            'expense_report_evidence' => ExpenseReportEvidence::class,
            'issued_invoice' => IssuedInvoice::class,
            'issued_invoice_evidence' => IssuedInvoiceEvidence::class,
            'payment' => Payment::class,
            'settlement' => Settlement::class,
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
