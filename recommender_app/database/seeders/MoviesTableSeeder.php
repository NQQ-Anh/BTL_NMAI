<?php

namespace Database\Seeders;

use App\Models\Genre;
use App\Models\Movie;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MoviesTableSeeder extends Seeder
{
    public function run(): void
    {
        $filePath = base_path('../python/dataset/movies.csv');
        if (!file_exists($filePath)) {
            $filePath = base_path('../movies_data.txt');
        }

        if (!file_exists($filePath)) {
            $this->command?->warn("Dataset file not found: {$filePath}");
            return;
        }

        $rows = array_map('str_getcsv', file($filePath));
        if (empty($rows)) {
            $this->command?->warn("Dataset file is empty: {$filePath}");
            return;
        }

        // Header expected: movie_id,title,genre,description
        array_shift($rows);
        $genreCache = [];

        DB::transaction(function () use ($rows, &$genreCache): void {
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

                $genres = $this->extractGenres($genreText);
                if (empty($genres)) {
                    $movie->genres()->detach();
                    continue;
                }

                $genreIds = [];
                foreach ($genres as $genreName) {
                    if (!isset($genreCache[$genreName])) {
                        $genreCache[$genreName] = Genre::firstOrCreate(['name' => $genreName]);
                    }
                    $genreIds[] = $genreCache[$genreName]->id;
                }

                $movie->genres()->sync($genreIds);
            }
        });
    }

    /**
     * Split genre text into normalized genre names.
     *
     * Accepts separators: comma, semicolon, slash, pipe.
     * If none found, the whole text is treated as one genre label.
     *
     * @return array<int, string>
     */
    private function extractGenres(string $genreText): array
    {
        if ($genreText === '') {
            return [];
        }

        $parts = preg_split('/[,\|;\/]+/u', $genreText) ?: [];
        $normalized = array_values(array_filter(array_map(
            static fn ($part) => trim((string) $part),
            $parts
        )));

        if (count($normalized) === 1 && $normalized[0] === $genreText) {
            return [$genreText];
        }

        return array_values(array_unique($normalized));
    }
}
