<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class VehicleGatePassAttachment extends BaseModel
{
    protected $table = 'vehicle_gate_pass_attachments';
    protected $fillable = ['gate_pass_id', 'disk', 'path', 'file_name', 'mime_type', 'file_size', 'uploaded_by', 'created_user_id', 'updated_user_id'];
    protected $appends = ['url'];

    public function gatePass(): BelongsTo { return $this->belongsTo(VehicleGatePass::class, 'gate_pass_id'); }

    public function getUrlAttribute(): ?string
    {
        try {
            return Storage::disk($this->disk)->temporaryUrl($this->path, now()->addMinutes(15));
        } catch (\Throwable) {
            return null;
        }
    }
}
