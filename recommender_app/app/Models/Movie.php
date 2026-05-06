<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Movie extends Model
{
    protected $table = 'movies';
    protected $fillable = [
        'title',
        'director',
        'genres',
        'overview',
        'release_year',
    ];

    public function genres()
    {
        return $this->belongsToMany(Genre::class, 'movie_genres');
    }

    /**
     * Keep backward compatibility for places that still read $movie->description.
     */
    public function getDescriptionAttribute(): string
    {
        return (string) ($this->overview ?? '');
    }
}
