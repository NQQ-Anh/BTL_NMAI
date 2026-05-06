<?php

namespace App\Http\Controllers;

use App\Models\Movie;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class MovieController extends Controller
{
    public function index(Request $request)
    {
        $title = trim((string) $request->query('title', $request->query('q', '')));
        $genre = trim((string) $request->query('genre', ''));
        $limit = min(max((int) $request->query('limit', 100), 1), 300);

        $query = Movie::query()->with('genres');

        if ($title !== '') {
            $query->where('title', 'like', '%' . $title . '%');
        }

        if ($genre !== '') {
            $query->whereHas('genres', function (Builder $relation) use ($genre) {
                $relation->where('name', 'like', '%' . $genre . '%');
            });
        }

        $movies = $query->orderBy('title')->limit($limit)->get();

        return response()->json([
            'status' => 'success',
            'data' => $movies->map(fn(Movie $movie) => $this->formatMovie($movie))->values(),
        ]);
    }

    public function show(string $id)
    {
        $movie = Movie::with('genres')->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $this->formatMovie($movie),
        ]);
    }

    public function recommendationsByMovie(string $id, Request $request)
    {
        $movie = Movie::with('genres')->findOrFail($id);
        $top = min(max((int) $request->query('top', 5), 1), 50);

        $result = $this->buildItemToItemRecommendations($movie, $top);

        return response()->json([
            'status' => 'success',
            'group' => 'item_to_item',
            'input_movie' => $this->formatMovie($movie),
            'data' => $result,
            'explanation' => 'Nhóm 1 (Item-to-Item): trả về Top-K sản phẩm có nội dung tương tự nhất.',
        ]);
    }

    public function itemToItemRecommendations(Request $request)
    {
        $validated = $request->validate([
            'movie_id' => 'required|integer|exists:movies,id',
            'top_k' => 'nullable|integer|min:1|max:50',
        ]);

        $movie = Movie::with('genres')->findOrFail((int) $validated['movie_id']);
        $topK = (int) ($validated['top_k'] ?? 5);

        $result = $this->buildItemToItemRecommendations($movie, $topK);

        return response()->json([
            'status' => 'success',
            'group' => 'item_to_item',
            'input_movie' => $this->formatMovie($movie),
            'data' => $result,
            'explanation' => 'Nhóm 1 (Item-to-Item): tương ứng mô-đun Khách hàng cũng xem.',
        ]);
    }

    public function userProfileRecommendations(Request $request)
    {
        $validated = $request->validate([
            'viewed_items' => 'required|array|min:1',
            'viewed_items.*.movie_id' => 'required|integer|exists:movies,id',
            'viewed_items.*.weight' => 'nullable|numeric|min:0.001',
            'top_k' => 'nullable|integer|min:1|max:50',
        ]);

        $topK = (int) ($validated['top_k'] ?? 5);
        $weightsByMovie = [];

        foreach ($validated['viewed_items'] as $item) {
            $movieId = (int) $item['movie_id'];
            $weight = isset($item['weight']) ? (float) $item['weight'] : 1.0;
            $weightsByMovie[$movieId] = ($weightsByMovie[$movieId] ?? 0.0) + $weight;
        }

        $result = $this->buildUserProfileRecommendationsFromWeights($weightsByMovie, $topK);

        return response()->json([
            'status' => 'success',
            'group' => 'user_profile_based',
            'input' => [
                'viewed_items' => $validated['viewed_items'],
            ],
            'data' => $result,
            'explanation' => 'Nhóm 2 (User Profile-Based): tạo vector hồ sơ người dùng từ trung bình có trọng số các vector TF-IDF.',
        ]);
    }

    public function tfidfByMovie(string $id, Request $request)
    {
        $movie = Movie::with('genres')->findOrFail($id);
        $top = min(max((int) $request->query('top', 20), 1), 50);

        $rows = $this->readCsvRows('tfidf_matrix.csv');
        $rows = $this->filterRowsForMovie($rows, (int) $movie->id, (string) $movie->title, 'title');

        if (empty($rows)) {
            return response()->json([
                'status' => 'success',
                'data' => [],
                'message' => 'No TF-IDF data found. Run python/preprocess_movies.py first.',
            ]);
        }

        $row = $rows[0];
        $terms = [];

        foreach ($row as $term => $value) {
            if (in_array($term, ['movie_id', 'title'], true)) {
                continue;
            }

            $score = (float) $value;
            if ($score <= 0.0) {
                continue;
            }

            $terms[] = [
                'term' => $term,
                'tfidf_value' => round($score, 6),
            ];
        }

        usort($terms, static fn(array $a, array $b): int => $b['tfidf_value'] <=> $a['tfidf_value']);
        $terms = array_slice($terms, 0, $top);

        foreach ($terms as $index => &$item) {
            $item['rank'] = $index + 1;
        }
        unset($item);

        return response()->json([
            'status' => 'success',
            'movie' => $this->formatMovie($movie),
            'data' => $terms,
        ]);
    }

    public function similaritiesByMovie(string $id, Request $request)
    {
        $movie = Movie::with('genres')->findOrFail($id);
        $limit = min(max((int) $request->query('limit', 30), 1), 200);

        $rows = $this->readCsvRows('cosine_similarity.csv');
        $rows = $this->filterRowsForMovie($rows, (int) $movie->id, (string) $movie->title, 'movie_title');

        if (empty($rows)) {
            return response()->json([
                'status' => 'success',
                'data' => [],
                'message' => 'No cosine similarity data found. Run python/preprocess_movies.py first.',
            ]);
        }

        usort($rows, static fn(array $a, array $b): int => (float) ($b['cosine_score'] ?? 0) <=> (float) ($a['cosine_score'] ?? 0));
        $rows = array_slice($rows, 0, $limit);

        $similarIds = array_values(array_unique(array_map(
            static fn(array $row): int => (int) ($row['similar_movie_id'] ?? 0),
            $rows
        )));

        /** @var Collection<int, Movie> $movieMap */
        $movieMap = Movie::with('genres')
            ->whereIn('id', $similarIds)
            ->get()
            ->keyBy('id');

        $data = [];
        foreach ($rows as $index => $row) {
            $similarId = (int) ($row['similar_movie_id'] ?? 0);
            $dbMovie = $movieMap->get($similarId);

            $data[] = [
                'rank' => $index + 1,
                'cosine_score' => round((float) ($row['cosine_score'] ?? 0), 6),
                'movie_id' => $similarId,
                'movie_title' => $dbMovie?->title ?? (string) ($row['similar_movie_title'] ?? ''),
            ];
        }

        return response()->json([
            'status' => 'success',
            'movie' => $this->formatMovie($movie),
            'data' => $data,
        ]);
    }

    public function getRecommendations(Request $request)
    {
        if ($request->boolean('list')) {
            $titles = Movie::query()
                ->whereNotNull('title')
                ->where('title', '!=', '')
                ->select('title')
                ->distinct()
                ->orderBy('title')
                ->pluck('title')
                ->values();

            return response()->json([
                'status' => 'success',
                'data' => $titles,
            ]);
        }

        $title = $request->query('title');
        if (!$title) {
            return response()->json(['status' => 'error', 'message' => 'Title is required'], 400);
        }

        try {
            $response = Http::get('http://127.0.0.1:8000/api/ai/recommend', [
                'title' => $title,
            ]);

            if ($response->successful()) {
                return response()->json($response->json());
            }

            return response()->json(['status' => 'error', 'message' => 'AI Service error'], 500);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'AI Service is offline'], 500);
        }
    }

    public function getDashboardRecommendations(Request $request)
    {
        $user = $request->user();

        $bookings = $user->bookings()->with('movie')->latest()->limit(5)->get();
        if ($bookings->isEmpty()) {
            $movies = Movie::with('genres')->inRandomOrder()->limit(5)->get();
            return response()->json(['status' => 'success', 'data' => $movies]);
        }

        $weightsByMovie = [];
        foreach ($bookings->values() as $index => $booking) {
            $weightsByMovie[(int) $booking->movie_id] = max(1.0, 5.0 - (float) $index);
        }

        $profileRecommendations = $this->buildUserProfileRecommendationsFromWeights($weightsByMovie, 5);

        if (!empty($profileRecommendations)) {
            $movies = array_map(static fn(array $item) => $item['movie'], $profileRecommendations);
            return response()->json([
                'status' => 'success',
                'data' => $movies,
            ]);
        }

        $lastMovie = $bookings->first()->movie;
        $itemRecommendations = $this->buildItemToItemRecommendations($lastMovie, 5);
        if (!empty($itemRecommendations)) {
            $movies = array_map(static fn(array $item) => $item['movie'], $itemRecommendations);
            return response()->json([
                'status' => 'success',
                'data' => $movies,
            ]);
        }

        $movies = Movie::with('genres')->inRandomOrder()->limit(5)->get();
        return response()->json(['status' => 'success', 'data' => $movies]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildItemToItemRecommendations(Movie $movie, int $topK): array
    {
        $rows = $this->readCsvRows('movie_recommendations.csv');
        $rows = $this->filterRowsForMovie($rows, (int) $movie->id, (string) $movie->title, 'movie_title');

        if (empty($rows)) {
            return [];
        }

        usort($rows, function (array $a, array $b): int {
            $rankA = (int) ($a['rank'] ?? PHP_INT_MAX);
            $rankB = (int) ($b['rank'] ?? PHP_INT_MAX);

            if ($rankA === $rankB) {
                return (float) ($b['cosine_score'] ?? 0) <=> (float) ($a['cosine_score'] ?? 0);
            }

            return $rankA <=> $rankB;
        });

        $rows = array_slice($rows, 0, $topK);
        $similarIds = array_values(array_unique(array_map(
            static fn(array $row): int => (int) ($row['similar_movie_id'] ?? 0),
            $rows
        )));

        /** @var Collection<int, Movie> $movieMap */
        $movieMap = Movie::with('genres')
            ->whereIn('id', $similarIds)
            ->get()
            ->keyBy('id');

        $result = [];
        foreach ($rows as $index => $row) {
            $similarId = (int) ($row['similar_movie_id'] ?? 0);
            $dbMovie = $movieMap->get($similarId);

            $result[] = [
                'rank' => (int) ($row['rank'] ?? ($index + 1)),
                'cosine_score' => round((float) ($row['cosine_score'] ?? 0), 6),
                'movie' => $dbMovie
                    ? $this->formatMovie($dbMovie)
                    : [
                        'id' => $similarId ?: null,
                        'title' => (string) ($row['similar_movie_title'] ?? ''),
                        'overview' => null,
                        'release_year' => null,
                        'director' => null,
                        'poster_url' => null,
                        'genres' => [],
                        'genres_text' => '',
                    ],
            ];
        }

        return $result;
    }

    /**
     * @param array<int, float> $weightsByMovie
     * @return array<int, array<string, mixed>>
     */
    private function buildUserProfileRecommendationsFromWeights(array $weightsByMovie, int $topK): array
    {
        $tfidfMap = $this->loadTfidfVectorsByMovieId();
        if (empty($tfidfMap)) {
            return [];
        }

        $firstVector = reset($tfidfMap);
        if (!is_array($firstVector) || empty($firstVector)) {
            return [];
        }

        $vectorLength = count($firstVector);
        $profileVector = array_fill(0, $vectorLength, 0.0);
        $totalWeight = 0.0;

        foreach ($weightsByMovie as $movieId => $weight) {
            $vector = $tfidfMap[(int) $movieId] ?? null;
            if (!is_array($vector)) {
                continue;
            }

            for ($i = 0; $i < $vectorLength; $i++) {
                $profileVector[$i] += (float) $weight * (float) $vector[$i];
            }

            $totalWeight += (float) $weight;
        }

        if ($totalWeight <= 0.0) {
            return [];
        }

        for ($i = 0; $i < $vectorLength; $i++) {
            $profileVector[$i] /= $totalWeight;
        }

        $excludedIds = array_map('intval', array_keys($weightsByMovie));
        $candidates = [];

        foreach ($tfidfMap as $movieId => $vector) {
            if (in_array((int) $movieId, $excludedIds, true)) {
                continue;
            }

            $score = $this->cosineScore($profileVector, $vector);
            $candidates[] = [
                'movie_id' => (int) $movieId,
                'cosine_score' => round($score, 6),
            ];
        }

        usort($candidates, static fn(array $a, array $b): int => $b['cosine_score'] <=> $a['cosine_score']);
        $candidates = array_slice($candidates, 0, $topK);

        /** @var Collection<int, Movie> $movieMap */
        $movieMap = Movie::with('genres')
            ->whereIn('id', array_column($candidates, 'movie_id'))
            ->get()
            ->keyBy('id');

        $result = [];
        foreach ($candidates as $index => $candidate) {
            $movie = $movieMap->get((int) $candidate['movie_id']);
            if (!$movie) {
                continue;
            }

            $result[] = [
                'rank' => $index + 1,
                'cosine_score' => (float) $candidate['cosine_score'],
                'movie' => $this->formatMovie($movie),
            ];
        }

        return $result;
    }

    /**
     * @return array<int, array<int, float>>
     */
    private function loadTfidfVectorsByMovieId(): array
    {
        $rows = $this->readCsvRows('tfidf_matrix.csv');
        if (empty($rows)) {
            return [];
        }

        $vectors = [];
        foreach ($rows as $row) {
            $movieId = (int) ($row['movie_id'] ?? 0);
            if ($movieId <= 0) {
                continue;
            }

            $vector = [];
            foreach ($row as $column => $value) {
                if (in_array($column, ['movie_id', 'title'], true)) {
                    continue;
                }
                $vector[] = (float) $value;
            }

            if (!empty($vector)) {
                $vectors[$movieId] = $vector;
            }
        }

        return $vectors;
    }

    /**
     * @param array<int, float> $vectorA
     * @param array<int, float> $vectorB
     */
    private function cosineScore(array $vectorA, array $vectorB): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        $length = min(count($vectorA), count($vectorB));
        for ($i = 0; $i < $length; $i++) {
            $a = (float) $vectorA[$i];
            $b = (float) $vectorB[$i];

            $dot += $a * $b;
            $normA += $a * $a;
            $normB += $b * $b;
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }

    private function formatMovie(Movie $movie): array
    {
        $genreColumn = trim((string) $movie->getRawOriginal('genres'));
        $genreList = $movie->relationLoaded('genres')
            ? $movie->genres->pluck('name')->filter()->values()->all()
            : $this->splitGenres($genreColumn);

        if (empty($genreList)) {
            $genreList = $this->splitGenres($genreColumn);
        }

        return [
            'id' => (int) $movie->id,
            'title' => (string) $movie->title,
            'overview' => (string) ($movie->overview ?? ''),
            'release_year' => $movie->release_year ? (int) $movie->release_year : null,
            'director' => $movie->director ? (string) $movie->director : null,
            'poster_url' => null,
            'genres' => $genreList,
            'genres_text' => $genreColumn !== '' ? $genreColumn : implode(', ', $genreList),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function splitGenres(string $value): array
    {
        if ($value === '') {
            return [];
        }

        $parts = preg_split('/[,\|;\/]+/u', $value) ?: [];
        $parts = array_values(array_filter(array_map(static fn($part) => trim((string) $part), $parts)));

        if (count($parts) === 1 && $parts[0] === $value) {
            return [$value];
        }

        return array_values(array_unique($parts));
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function readCsvRows(string $fileName): array
    {
        static $cache = [];

        if (isset($cache[$fileName])) {
            return $cache[$fileName];
        }

        $path = base_path('../python/output/' . $fileName);
        if (!file_exists($path)) {
            $cache[$fileName] = [];
            return [];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $cache[$fileName] = [];
            return [];
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            $cache[$fileName] = [];
            return [];
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);

        $rows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if ($line === [null] || $line === []) {
                continue;
            }

            $row = [];
            foreach ($header as $idx => $column) {
                $row[$column] = (string) ($line[$idx] ?? '');
            }
            $rows[] = $row;
        }

        fclose($handle);
        $cache[$fileName] = $rows;

        return $rows;
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return array<int, array<string, string>>
     */
    private function filterRowsForMovie(array $rows, int $movieId, string $movieTitle, string $titleColumn): array
    {
        $byId = array_values(array_filter($rows, static fn(array $row): bool => (int) ($row['movie_id'] ?? 0) === $movieId));
        if (!empty($byId)) {
            return $byId;
        }

        $normalizedTitle = $this->normalizeText($movieTitle);

        return array_values(array_filter($rows, function (array $row) use ($normalizedTitle, $titleColumn): bool {
            $candidate = (string) ($row[$titleColumn] ?? $row['title'] ?? '');
            return $this->normalizeText($candidate) === $normalizedTitle;
        }));
    }

    private function normalizeText(string $value): string
    {
        $value = mb_strtolower($value);
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $normalized = $ascii !== false ? $ascii : $value;
        $normalized = preg_replace('/[^a-z0-9]+/i', '', $normalized);

        return $normalized ?? '';
    }
}
