<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Department extends Model
{
    use HasFactory, SoftDeletes;

    public const UNASSIGNED_CODE = 'CHUA-PHAN-KHOA';

    protected $fillable = [
        'code',
        'name',
        'short_name',
        'phone',
        'head_name',
    ];

    public static function unassigned(): ?self
    {
        return static::where('code', self::UNASSIGNED_CODE)->first();
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function locations()
    {
        return $this->hasMany(Location::class);
    }

    public function equipment()
    {
        return $this->hasMany(Equipment::class);
    }

    public function inventorySessions()
    {
        return $this->hasMany(InventorySession::class);
    }

    public function fromDepartmentHistories()
    {
        return $this->hasMany(EquipmentDepartmentHistory::class, 'from_department_id');
    }

    public function toDepartmentHistories()
    {
        return $this->hasMany(EquipmentDepartmentHistory::class, 'to_department_id');
    }
}
