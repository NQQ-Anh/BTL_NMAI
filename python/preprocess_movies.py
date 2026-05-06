#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Preprocess movie data from MySQL and export recommendation artifacts.
"""

from __future__ import annotations

import argparse
import os
import re
from pathlib import Path
from typing import Iterable
from urllib.parse import quote_plus
import pandas as pd
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.metrics.pairwise import cosine_similarity
from sqlalchemy import create_engine, text
try:
    from underthesea import word_tokenize  # type: ignore
    HAS_UNDERTHESEA = True
except ImportError:
    HAS_UNDERTHESEA = False


DEFAULT_TOP_N = 5
DEFAULT_MAX_FEATURES = 500
DEFAULT_ENV_PATH = Path(__file__).resolve().parents[1] / "recommender_app" / ".env"
EXPECTED_COLUMNS = ["movie_id", "title", "genre", "description"]
VI_FIXED_WORDS = [
    "hành động",
    "khoa học viễn tưởng",
    "hoạt hình",
    "phiêu lưu",
    "tội phạm",
    "tâm lý",
    "tình cảm",
    "kinh dị",
    "gia đình",
]


def clean_text(value: object) -> str:
    """Lowercase, remove special chars, normalize spaces."""
    if value is None or (isinstance(value, float) and pd.isna(value)):
        return ""

    text_value = str(value).lower()
    text_value = re.sub(r"[^\w\s]", " ", text_value, flags=re.UNICODE)
    text_value = re.sub(r"\s+", " ", text_value).strip()
    return text_value


def tokenize_vietnamese(text_value: str, use_underthesea: bool = True) -> str:
    """
    Step 2b - Vietnamese word segmentation.

    Use underthesea.word_tokenize(format="text") so multi-word terms become
    a single token joined by underscore, e.g.:
    - "hành động" -> "hành_động"
    - "khoa học viễn tưởng" -> "khoa_học_viễn_tưởng"
    """
    normalized = clean_text(text_value)
    if not normalized:
        return ""

    if use_underthesea and HAS_UNDERTHESEA:
        try:
            segmented = word_tokenize(normalized, format="text", fixed_words=VI_FIXED_WORDS)
        except TypeError:
            # Backward compatibility for underthesea versions without fixed_words arg.
            segmented = word_tokenize(normalized, format="text")
        # Normalize spaces but keep underscore so TF-IDF treats joined words as one token.
        segmented = re.sub(r"\s+", " ", str(segmented)).strip()
        return segmented

    return normalized


def ensure_columns(df: pd.DataFrame, required: Iterable[str]) -> pd.DataFrame:
    """Guarantee required columns exist."""
    for column in required:
        if column not in df.columns:
            df[column] = ""
    return df


def build_content(df: pd.DataFrame, use_underthesea: bool = True) -> pd.DataFrame:
    """Create cleaned text fields and combined `content` column."""
    df["title"] = df["title"].fillna("")
    df["genre"] = df["genre"].fillna("")
    df["description"] = df["description"].fillna("")

    df["title_clean"] = df["title"].map(clean_text)
    df["genre_clean"] = df["genre"].map(clean_text)
    df["description_clean"] = df["description"].map(clean_text)

    df["content_raw"] = (
        df["title_clean"]
        + " "
        + df["genre_clean"]
        + " "
        + df["description_clean"]
    ).str.replace(r"\s+", " ", regex=True).str.strip()
    df["content"] = df["content_raw"].map(lambda value: tokenize_vietnamese(value, use_underthesea))

    return df


def parse_env_file(env_path: Path) -> dict[str, str]:
    """Read key/value pairs from a simple .env file."""
    if not env_path.exists():
        return {}

    env_data: dict[str, str] = {}
    for raw_line in env_path.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue

        key, value = line.split("=", 1)
        key = key.strip()
        value = value.strip().strip("'").strip('"')
        env_data[key] = value

    return env_data


def build_db_url(env_path: Path) -> str:
    """Build SQLAlchemy URL from OS env + Laravel .env defaults."""
    env_values = parse_env_file(env_path)

    driver = os.getenv("DB_CONNECTION", env_values.get("DB_CONNECTION", "mysql"))
    if driver != "mysql":
        raise RuntimeError(f"Unsupported DB_CONNECTION: {driver}. Expected mysql.")

    host = os.getenv("DB_HOST", env_values.get("DB_HOST", "127.0.0.1"))
    port = os.getenv("DB_PORT", env_values.get("DB_PORT", "3306"))
    database = os.getenv("DB_DATABASE", env_values.get("DB_DATABASE", "film"))
    username = os.getenv("DB_USERNAME", env_values.get("DB_USERNAME", "root"))
    password = os.getenv("DB_PASSWORD", env_values.get("DB_PASSWORD", ""))

    user_safe = quote_plus(username)
    password_safe = quote_plus(password)

    return f"mysql+pymysql://{user_safe}:{password_safe}@{host}:{port}/{database}"


def load_movies_from_db(db_url: str) -> pd.DataFrame:
    """Load movie data from MySQL DB using existing Laravel schema."""
    query = text(
        """
        SELECT
    m.id AS movie_id,
    m.title,
    COALESCE(
        NULLIF(GROUP_CONCAT(DISTINCT g.name ORDER BY g.name SEPARATOR ' '), ''),
        ''
    ) AS genre,
    COALESCE(m.overview, '') AS description
FROM movies m
LEFT JOIN movie_genres mg ON mg.movie_id = m.id
LEFT JOIN genres g ON g.id = mg.genre_id
GROUP BY m.id, m.title, m.overview
ORDER BY m.id;
        """
    )

    engine = create_engine(db_url)
    try:
        return pd.read_sql(query, engine)
    finally:
        engine.dispose()


def build_reliability_reports(
    movies: pd.DataFrame,
    tfidf_matrix,
    cosine_matrix,
    top_n: int,
    feature_count: int,
) -> tuple[pd.DataFrame, pd.DataFrame]:
    """
    Build reliability metrics for demo:
    - Per-movie confidence metrics.
    - Global summary metrics.
    """
    movie_count = len(movies)
    if movie_count == 0:
        empty = pd.DataFrame()
        return empty, empty

    top_k = min(max(int(top_n), 1), max(movie_count - 1, 1))
    non_zero_terms = (tfidf_matrix > 0).sum(axis=1).A1.tolist()
    token_counts = movies["content"].fillna("").map(lambda value: len(str(value).split())).astype(int).tolist()

    rows: list[dict[str, object]] = []
    all_non_self_scores: list[float] = []

    for i in range(movie_count):
        base_id = int(movies.iloc[i]["movie_id"])
        base_title = str(movies.iloc[i]["title"])
        scores = [float(cosine_matrix[i][j]) for j in range(movie_count) if j != i]
        scores.sort(reverse=True)
        all_non_self_scores.extend(scores)

        top_scores = scores[:top_k]
        top1 = top_scores[0] if len(top_scores) >= 1 else 0.0
        top2 = top_scores[1] if len(top_scores) >= 2 else 0.0
        topk_avg = float(sum(top_scores) / len(top_scores)) if top_scores else 0.0
        topk_std = float(pd.Series(top_scores, dtype=float).std(ddof=0)) if top_scores else 0.0
        gap_top1_top2 = max(top1 - top2, 0.0)
        similarity_ge_03_ratio = (
            float(sum(1 for score in scores if score >= 0.30) / len(scores)) if scores else 0.0
        )

        term_richness = min(float(non_zero_terms[i]) / max(feature_count, 1), 1.0)
        confidence_score = (
            0.45 * topk_avg
            + 0.30 * top1
            + 0.15 * gap_top1_top2
            + 0.10 * term_richness
        )
        confidence_score = min(max(confidence_score, 0.0), 1.0)

        rows.append(
            {
                "movie_id": base_id,
                "movie_title": base_title,
                "content_token_count": token_counts[i],
                "non_zero_tfidf_terms": int(non_zero_terms[i]),
                "top1_cosine": round(top1, 6),
                "top2_cosine": round(top2, 6),
                "topk_avg_cosine": round(topk_avg, 6),
                "topk_std_cosine": round(topk_std, 6),
                "gap_top1_top2": round(gap_top1_top2, 6),
                "similarity_ge_0_30_ratio": round(similarity_ge_03_ratio, 6),
                "confidence_score": round(confidence_score, 6),
            }
        )

    reliability_df = pd.DataFrame(rows)

    if not reliability_df.empty:
        scores = reliability_df["confidence_score"].astype(float)
        score_min = float(scores.min())
        score_max = float(scores.max())

        if score_max == score_min:
            reliability_df["confidence_level"] = "medium"
        else:
            q33 = float(scores.quantile(0.33))
            q66 = float(scores.quantile(0.66))

            def map_level(score: float) -> str:
                if score >= q66:
                    return "high"
                if score >= q33:
                    return "medium"
                return "low"

            reliability_df["confidence_level"] = scores.map(map_level)

    all_series = pd.Series(all_non_self_scores, dtype=float) if all_non_self_scores else pd.Series([0.0], dtype=float)
    summary_df = pd.DataFrame(
        [
            {
                "movie_count": movie_count,
                "tfidf_feature_count": int(feature_count),
                "top_k_evaluated": int(top_k),
                "avg_top1_cosine": round(float(reliability_df["top1_cosine"].mean()) if not reliability_df.empty else 0.0, 6),
                "avg_topk_cosine": round(float(reliability_df["topk_avg_cosine"].mean()) if not reliability_df.empty else 0.0, 6),
                "avg_confidence_score": round(float(reliability_df["confidence_score"].mean()) if not reliability_df.empty else 0.0, 6),
                "high_confidence_ratio": round(float((reliability_df["confidence_level"] == "high").mean()) if "confidence_level" in reliability_df else 0.0, 6),
                "pairwise_cosine_mean": round(float(all_series.mean()), 6),
                "pairwise_cosine_std": round(float(all_series.std(ddof=0)), 6),
                "pairwise_cosine_p90": round(float(all_series.quantile(0.90)), 6),
            }
        ]
    )

    return reliability_df, summary_df


def preprocess_movies(
    output_dir: Path,
    top_n: int = DEFAULT_TOP_N,
    max_features: int = DEFAULT_MAX_FEATURES,
    env_path: Path = DEFAULT_ENV_PATH,
    use_underthesea: bool = True,
) -> None:
    output_dir.mkdir(parents=True, exist_ok=True)

    db_url = build_db_url(env_path)
    print(f"Reading movies from DB: {db_url.rsplit('@', 1)[-1]}")
    movies = load_movies_from_db(db_url)

    movies = ensure_columns(movies, EXPECTED_COLUMNS)

    if "movie_id" not in movies.columns or movies["movie_id"].isna().all():
        movies["movie_id"] = range(1, len(movies) + 1)

    movies["movie_id"] = pd.to_numeric(movies["movie_id"], errors="coerce").fillna(0).astype(int)
    movies = movies[movies["title"].astype(str).str.strip() != ""].copy()

    if movies.empty:
        raise ValueError("No movie data found to preprocess.")

    movies = build_content(movies, use_underthesea=use_underthesea)

    if movies["content"].str.strip().eq("").all():
        raise ValueError("All movie content is empty after cleaning.")

    # Keep underscore tokens from Vietnamese segmentation as a single feature term.
    vectorizer = TfidfVectorizer(
        max_features=max_features,
        lowercase=False,
        token_pattern=r"(?u)\b[\w_]+\b",
    )
    tfidf_matrix = vectorizer.fit_transform(movies["content"])
    terms = vectorizer.get_feature_names_out()

    tfidf_df = pd.DataFrame(tfidf_matrix.toarray(), columns=terms)
    tfidf_df.insert(0, "title", movies["title"].values)
    tfidf_df.insert(0, "movie_id", movies["movie_id"].values)

    cosine_matrix = cosine_similarity(tfidf_matrix)

    similarity_rows = []
    recommendation_rows = []

    for i in range(len(movies)):
        base_id = int(movies.iloc[i]["movie_id"])
        base_title = movies.iloc[i]["title"]

        scored = [(j, float(cosine_matrix[i][j])) for j in range(len(movies)) if j != i]
        scored.sort(key=lambda x: x[1], reverse=True)

        for rank, (j, score) in enumerate(scored, start=1):
            similar_id = int(movies.iloc[j]["movie_id"])
            similar_title = movies.iloc[j]["title"]

            row = {
                "movie_id": base_id,
                "movie_title": base_title,
                "similar_movie_id": similar_id,
                "similar_movie_title": similar_title,
                "cosine_score": round(score, 6),
                "rank": rank,
            }
            similarity_rows.append(row)

            if rank <= top_n:
                recommendation_rows.append(row)

    similarities_df = pd.DataFrame(similarity_rows)
    recommendations_df = pd.DataFrame(recommendation_rows)
    reliability_df, reliability_summary_df = build_reliability_reports(
        movies=movies,
        tfidf_matrix=tfidf_matrix,
        cosine_matrix=cosine_matrix,
        top_n=top_n,
        feature_count=len(terms),
    )

    movies_processed = movies[
        [
            "movie_id",
            "title",
            "genre",
            "description",
            "title_clean",
            "genre_clean",
            "description_clean",
            "content",
        ]
    ]

    movies_processed.to_csv(output_dir / "movies_processed.csv", index=False, encoding="utf-8-sig")
    tfidf_df.to_csv(output_dir / "tfidf_matrix.csv", index=False, encoding="utf-8-sig")
    similarities_df.to_csv(output_dir / "cosine_similarity.csv", index=False, encoding="utf-8-sig")
    recommendations_df.to_csv(output_dir / "movie_recommendations.csv", index=False, encoding="utf-8-sig")
    reliability_df.to_csv(output_dir / "recommendation_reliability.csv", index=False, encoding="utf-8-sig")
    reliability_summary_df.to_csv(output_dir / "recommendation_reliability_summary.csv", index=False, encoding="utf-8-sig")

    print("Preprocessing completed.")
    print(f"Input records: {len(movies)}")
    print(f"TF-IDF terms: {len(terms)}")
    if use_underthesea and HAS_UNDERTHESEA:
        print("Tokenizer: underthesea (Vietnamese word segmentation)")
    elif use_underthesea and not HAS_UNDERTHESEA:
        print("Tokenizer: fallback (underthesea not installed)")
    else:
        print("Tokenizer: disabled")
    print("Reliability report files:")
    print(f"- {output_dir / 'recommendation_reliability.csv'}")
    print(f"- {output_dir / 'recommendation_reliability_summary.csv'}")
    print(f"Outputs written to: {output_dir}")


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Preprocess movies with TF-IDF + cosine similarity.")
    parser.add_argument(
        "--env-file",
        type=Path,
        default=DEFAULT_ENV_PATH,
        help="Path to Laravel .env file used for DB connection.",
    )
    parser.add_argument(
        "--output",
        type=Path,
        default=Path(__file__).resolve().parent / "output",
        help="Directory for output CSV files (default: python/output).",
    )
    parser.add_argument(
        "--top-n",
        type=int,
        default=DEFAULT_TOP_N,
        help="Top N recommendations per movie (default: 5).",
    )
    parser.add_argument(
        "--max-features",
        type=int,
        default=DEFAULT_MAX_FEATURES,
        help="Maximum number of TF-IDF features (default: 500).",
    )
    parser.add_argument(
        "--no-underthesea",
        action="store_true",
        help="Disable underthesea tokenization.",
    )
    return parser.parse_args()


if __name__ == "__main__":
    args = parse_args()
    preprocess_movies(
        output_dir=args.output,
        top_n=args.top_n,
        max_features=args.max_features,
        env_path=args.env_file,
        use_underthesea=not args.no_underthesea,
    )
