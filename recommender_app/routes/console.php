<?php

use App\Models\Genre;
use App\Models\Movie;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('movies:import-csv {path? : Path to CSV file}', function (?string $path = null) {
    $candidatePath = $path
        ? base_path($path)
        : base_path('../python/dataset/movies.csv');

    if (!file_exists($candidatePath)) {
        $this->error("Dataset not found: {$candidatePath}");
        return self::FAILURE;
    }

    $rows = array_map('str_getcsv', file($candidatePath));
    if (count($rows) <= 1) {
        $this->warn('CSV has no data rows.');
        return self::SUCCESS;
    }

    array_shift($rows); // skip header
    $genreCache = [];
    $imported = 0;

    DB::transaction(function () use ($rows, &$genreCache, &$imported): void {
        foreach ($rows as $row) {
            if (count($row) < 4) {
                continue;
            }

            $title = trim((string) $row[1]);
            $genreText = trim((string) $row[2]);
            $overview = trim((string) $row[3]);

            if ($title === '') {
                continue;
            }

            $movie = Movie::updateOrCreate(
                ['title' => $title],
                [
                    'overview' => $overview,
                    'genres' => $genreText,
                    'release_year' => 2023,
                ]
            );

            $parts = preg_split('/[,\|;\/]+/u', $genreText) ?: [];
            $genres = array_values(array_filter(array_map(
                static fn ($part) => trim((string) $part),
                $parts
            )));

            if (count($genres) === 1 && $genres[0] === $genreText) {
                $genres = [$genreText];
            }

            $genreIds = [];
            foreach (array_unique($genres) as $genreName) {
                if ($genreName === '') {
                    continue;
                }
                if (!isset($genreCache[$genreName])) {
                    $genreCache[$genreName] = Genre::firstOrCreate(['name' => $genreName]);
                }
                $genreIds[] = $genreCache[$genreName]->id;
            }

            $movie->genres()->sync($genreIds);
            $imported++;
        }
    });

    $this->info("Imported/updated {$imported} movies from CSV.");
    return self::SUCCESS;
})->purpose('Import movies from CSV (movie_id,title,genre,description).');
