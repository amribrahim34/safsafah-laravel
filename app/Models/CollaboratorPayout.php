<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CollaboratorPayout extends Model
{
    use HasFactory;

    protected $fillable = [
        'collaborator_id',
        'amount',
        'method',
        'reference',
        'notes',
        'paid_at',
        'created_by_admin_id',
    ];

    protected $casts = [
        'amount'  => 'float',
        'paid_at' => 'datetime',
    ];

    public function collaborator()
    {
        return $this->belongsTo(Collaborator::class);
    }

    public function commissions()
    {
        return $this->hasMany(CollaboratorCommission::class, 'payout_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }
}
