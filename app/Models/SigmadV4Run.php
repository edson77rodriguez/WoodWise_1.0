<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SigmadV4Run extends Model {
    protected $fillable = ['request_id','mosaic_id','actor_id','source_sha256','payload','state','snapshot'];
    protected $casts = ['payload'=>'array','snapshot'=>'array'];
    public function mosaic() { return $this->belongsTo(Mosaic::class); }
}
