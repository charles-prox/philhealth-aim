<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'must_change_password',
        'password_changed_at',
        'employee_id',
        'two_factor_enabled',
        'two_factor_secret',
        'two_factor_code',
        'two_factor_expires_at',
        'office_id',
        'is_active',
        'deactivated_at',
    ];

    /**
     * The verified Employee HR profile linked to this user account.
     * This is the single source of truth for all audit-trail actor resolution.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /**
     * Officer roles that review, process, or oversee procurement documents across offices.
     *
     * @var list<string>
     */
    public const OFFICER_ROLES = [
        'System Admin',
        'Procurement Officer',
        'CU Admin Officer',
        'Budget Officer',
        'Admin Head',
        'MSD Head',
        'Office Head',
        'Regional Vice President',
        'Auditor',
        'Regional Canvasser',
        'Canvasser',
    ];

    /**
     * Whether this user acts as an officer/signatory (eligible to see End-User/Office columns).
     * Users who only hold the "Admin Designate" role return false.
     */
    public function isOfficerViewer(): bool
    {
        if ($this->hasAnyRole(self::OFFICER_ROLES)) {
            return true;
        }

        return (bool) ($this->employee_id && SignatoryRegistry::isEmployeeSignatory($this->employee_id));
    }

    /**
     * Whether this user can view documents across all offices and use the Office filter dropdown.
     */
    public function canFilterByAllOffices(): bool
    {
        if ($this->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'CU Admin Officer',
            'Budget Officer',
            'Admin Head',
            'MSD Head',
            'Regional Vice President',
            'Auditor',
            'Regional Canvasser',
            'Canvasser',
        ])) {
            return true;
        }

        return (bool) ($this->employee_id && SignatoryRegistry::isEmployeeSignatory($this->employee_id));
    }

    /**
     * Whether this user is strictly an Admin Designate (non-officer end-user).
     */
    public function isDocumentCustodianOnly(): bool
    {
        return !$this->isOfficerViewer();
    }

    /**
     * Whether this user can add/edit suppliers and upload supplier compliance documents.
     */
    public function canManageSuppliers(): bool
    {
        if ($this->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Admin Designate',
            'Office Head',
            'Regional Canvasser',
            'Canvasser',
            'Inventory Manager',
        ])) {
            return true;
        }

        if ($this->employee_id) {
            return SignatoryRegistry::where('position_code', 'OFFICIAL_CANVASSER')
                ->get()
                ->contains(fn ($slot) => (int) $slot->getActiveSignatoryId() === (int) $this->employee_id);
        }

        return false;
    }

    /**
     * Whether this user serves as a Regional Canvasser (distinct from plain office Canvasser):
     * holds the "Regional Canvasser" role OR occupies the Regional Office OFFICIAL_CANVASSER slot.
     */
    public function isRegionalCanvasser(): bool
    {
        if ($this->hasRole('Regional Canvasser')) {
            return true;
        }

        if ($this->employee_id) {
            $regionalCanvasserId = SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null);

            return $regionalCanvasserId !== null && (int) $this->employee_id === (int) $regionalCanvasserId;
        }

        return false;
    }

    /**
     * Whether this user can view all offices' PRs in the Procurement Portal PR Tracker.
     * Strictly limited to Admin and Regional Canvasser.
     */
    public function canViewAllOfficesInPrTracker(): bool
    {
        return $this->hasRole('System Admin') || $this->isRegionalCanvasser();
    }

    /**
     * Whether this user may open the Canvassing & AOC Desk and the Abstract of Canvass Builder.
     * Strictly limited to the System Admin and the Regional Canvasser.
     */
    public function canBuildAoc(): bool
    {
        return $this->hasRole('System Admin') || $this->isRegionalCanvasser();
    }

    /**
     * Generate and save a new 2FA code.
     */
    public function generateTwoFactorCode(): void
    {
        $this->timestamps = false;
        $this->two_factor_code = rand(100000, 999999);
        $this->two_factor_expires_at = now()->addMinutes(10);
        $this->save();
    }

    /**
     * Reset the 2FA code.
     */
    public function resetTwoFactorCode(): void
    {
        $this->timestamps = false;
        $this->two_factor_code = null;
        $this->two_factor_expires_at = null;
        $this->save();
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }
}
