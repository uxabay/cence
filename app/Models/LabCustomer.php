<?php

namespace App\Models;

use App\Enums\CustomerStatusEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class LabCustomer extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'lab_customers';

    protected $fillable = [
        'name',
        'customer_category_id',
        'contact_person',
        'phone',
        'address',
        'city',
        'postal_code',
        'tax_id',
        'organization_code',
        'encryption_key',
        'last_update_at',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'status' => CustomerStatusEnum::class,
        'last_update_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | Boot events for audit fields
    |--------------------------------------------------------------------------
    */
    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (Auth::check()) {
                $model->created_by = Auth::id();
                $model->updated_by = Auth::id();
            }
        });

        static::updating(function ($model) {
            if (Auth::check()) {
                $model->updated_by = Auth::id();
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Activity Log
    |--------------------------------------------------------------------------
    */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('lab.customer')
            ->logFillable()
            ->setDescriptionForEvent(fn (string $eventName) => "Customer record has been {$eventName}");
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class, 'customer_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'lab_customer_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CustomerCategory::class, 'customer_category_id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(LabCustomerEmail::class, 'lab_customer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */
    public function scopeActive($query)
    {
        return $query->where('status', CustomerStatusEnum::Active);
    }

    public function scopeInactive($query)
    {
        return $query->where('status', CustomerStatusEnum::Inactive);
    }

    public function scopeArchived($query)
    {
        return $query->where('status', CustomerStatusEnum::Archived);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Μετρά πόσοι πελάτες ανήκουν σε μια κατηγορία.
     */
    public static function countByCategory(int $categoryId): int
    {
        return static::where('customer_category_id', $categoryId)->count();
    }

    /**
     * Επιστρέφει την κύρια διεύθυνση από τις ενεργές διευθύνσεις του πελάτη.
     */
    public function getPrimaryEmailAttribute(): ?string
    {
        if ($this->relationLoaded('emails')) {
            return $this->emails->firstWhere('is_primary', true)?->email;
        }

        return $this->emails()
            ->whereNull('deleted_at')
            ->where('is_primary', true)
            ->value('email');
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->getLabel() ?? '-';
    }

    public function getFullAddressAttribute(): string
    {
        $parts = array_filter([
            $this->address,
            $this->postal_code,
            $this->city,
        ]);

        return implode(', ', $parts);
    }

    /**
     * Business rule: Δεν διαγράφεται πελάτης όταν έχει συνδεδεμένα πρωτόκολλα (registrations).
     */
    public function canBeDeleted(): bool
    {
        return ! $this->registrations()->exists()
            && ! $this->contracts()->exists();
    }

    public function deletionBlockers(bool $withCounts = false): array
    {
        $blockers = [];

        if ($this->registrations()->exists()) {
            $blockers['registrations'] = $withCounts ? $this->registrations()->count() : true;
        }

        if ($this->contracts()->exists()) {
            $blockers['contracts'] = $withCounts ? $this->contracts()->count() : true;
        }

        return $blockers;
    }
}
