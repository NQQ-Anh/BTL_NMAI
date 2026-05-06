

from __future__ import annotations

from pathlib import Path
from typing import Any
import pandas as pd


class ContentBasedRecommender:
    def __init__(self, output_dir: str | Path = "python/output") -> None:
        self.output_dir = Path(output_dir)
        self.movies_processed = pd.read_csv(self.output_dir / "movies_processed.csv")
        self.tfidf_matrix = pd.read_csv(self.output_dir / "tfidf_matrix.csv")
        self.cosine_similarity = pd.read_csv(self.output_dir / "cosine_similarity.csv")
        self.recommendations = pd.read_csv(self.output_dir / "movie_recommendations.csv")

    def get_top_recommendations(self, movie_id: int, top_n: int = 5) -> list[dict[str, Any]]:
        df = self.recommendations[self.recommendations["movie_id"] == movie_id].copy()
        df = df.sort_values(by=["rank"], ascending=True).head(top_n)
        return df.to_dict(orient="records")

    def get_similarities(self, movie_id: int, limit: int | None = None) -> list[dict[str, Any]]:
        df = self.cosine_similarity[self.cosine_similarity["movie_id"] == movie_id].copy()
        df = df.sort_values(by=["cosine_score"], ascending=False)
        if limit is not None:
            df = df.head(limit)
        return df.to_dict(orient="records")

    def get_top_tfidf_terms(self, movie_id: int, top_k: int = 20) -> list[dict[str, Any]]:
        movie_row = self.tfidf_matrix[self.tfidf_matrix["movie_id"] == movie_id]
        if movie_row.empty:
            return []

        row = movie_row.iloc[0].to_dict()
        row.pop("movie_id", None)
        row.pop("title", None)

        pairs = [{"term": term, "tfidf_value": float(value)} for term, value in row.items()]
        pairs = [item for item in pairs if item["tfidf_value"] > 0]
        pairs.sort(key=lambda x: x["tfidf_value"], reverse=True)
        return pairs[:top_k]

    def find_movie_by_title(self, title: str) -> dict[str, Any] | None:
        matched = self.movies_processed[self.movies_processed["title"].str.lower() == title.lower()]
        if matched.empty:
            return None
        return matched.iloc[0].to_dict()

