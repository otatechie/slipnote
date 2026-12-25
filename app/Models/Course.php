<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Course extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['code', 'title', 'slug', 'position'];

    protected $casts = ['past_at' => 'datetime'];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class);
    }

    // As for a whole board: rows first, in one transaction, then files, so a
    // failure part way leaves at worst an unreferenced file. Reports go with
    // their files by foreign key.
    public function purge(): void
    {
        $paths = DB::transaction(function () {
            $paths = $this->materials()->pluck('stored_path');
            $this->materials()->delete();
            $this->delete();

            return $paths;
        });

        $paths->each(fn ($path) => Storage::disk('local')->delete($path));
    }
}
