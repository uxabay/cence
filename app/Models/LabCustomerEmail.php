<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class LabCustomerEmail extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'lab_customer_emails';

    protected $fillable = [
        'lab_customer_id',
        'email',
        'is_primary',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    /*
    |--------------------------------------------------------------------------
    | Boot events for audit fields
    |--------------------------------------------------------------------------
    */
    protected static function booted(): void
    {
        // 📌 Audit fields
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
            ->useLogName('lab.customer_email')
            ->logFillable()
            ->setDescriptionForEvent(fn (string $eventName) => "Customer email record has been {$eventName}");
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(LabCustomer::class, 'lab_customer_id');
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
    public function scopePrimary($query)
    {
        return $query->where('is_primary', true);
    }

    protected function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value === null ? null : trim($value);
    }

    public function scopeForCustomer($query, int $customerId)
    {
        return $query->where('lab_customer_id', $customerId);
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors & Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Επιστρέφει αν το email είναι κύριο, με ανθρώπινη ετικέτα.
     */
    public function getPrimaryLabelAttribute(): string
    {
        return $this->is_primary ? 'Κύριο' : 'Δευτερεύον';
    }

    /**
     * Σύντομη περιγραφή για προβολή π.χ. σε πίνακα.
     */
    public function getDisplayLabelAttribute(): string
    {
        return $this->is_primary
            ? "{$this->email} (Κύριο)"
            : $this->email;
    }
}
