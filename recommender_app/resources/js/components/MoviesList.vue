<template>
    <div class="movies-page py-4 py-md-5">
        <div class="container">
            <div class="hero-card p-4 p-md-5 mb-4">
                <h1 class="mb-2">Demo Gợi Ý Phim - Content Based Filtering</h1>
                <p class="mb-0 hero-text">
                    Hệ thống sử dụng TF-IDF để biến nội dung phim thành vector đặc trưng.
                    Sau đó dùng cosine similarity để đo độ tương đồng giữa các phim.
                    Phim có điểm cosine similarity càng cao thì càng được đề xuất.
                </p>
            </div>

            <div class="filter-card p-3 p-md-4 mb-4">
                <div class="row g-3">
                    <div class="col-12 col-md-5">
                        <label class="form-label">Tìm theo tên phim</label>
                        <input
                            v-model="searchTitle"
                            type="text"
                            class="form-control"
                            placeholder="Ví dụ: Bố Già"
                            @keyup.enter="fetchMovies"
                        />
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label">Tìm theo thể loại</label>
                        <input
                            v-model="searchGenre"
                            type="text"
                            class="form-control"
                            placeholder="Ví dụ: Hành động"
                            @keyup.enter="fetchMovies"
                        />
                    </div>
                    <div class="col-12 col-md-2 d-flex align-items-end">
                        <button class="btn btn-primary w-100" :disabled="loading" @click="fetchMovies">
                            {{ loading ? "Đang tải..." : "Tìm kiếm" }}
                        </button>
                    </div>
                </div>
            </div>

            <p v-if="errorMessage" class="text-danger mb-3">{{ errorMessage }}</p>

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="mb-0 list-title">Danh sách phim</h4>
                <small class="text-muted">Tổng: {{ movies.length }} phim</small>
            </div>

            <div class="row g-3">
                <div v-for="movie in movies" :key="movie.id" class="col-12 col-md-6 col-lg-4">
                    <div class="movie-card h-100">
                        <div class="p-3 p-md-4">
                            <h5 class="mb-2 movie-title">{{ movie.title }}</h5>
                            <p class="movie-genre mb-2">{{ movie.genres_text || movie.genres?.join(", ") }}</p>
                            <p class="movie-overview mb-3">{{ shortOverview(movie.overview) }}</p>
                            <button class="btn btn-outline-primary btn-sm" @click="goToDetail(movie.id)">
                                Xem chi tiết phim
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <p v-if="!loading && !movies.length" class="text-muted mt-4">Không tìm thấy phim phù hợp.</p>
        </div>
    </div>
</template>

<script>
import axios from "axios";

export default {
    name: "MoviesList",
    data() {
        return {
            searchTitle: "",
            searchGenre: "",
            movies: [],
            loading: false,
            errorMessage: "",
        };
    },
    mounted() {
        this.fetchMovies();
    },
    methods: {
        async fetchMovies() {
            this.loading = true;
            this.errorMessage = "";

            try {
                const response = await axios.get("/api/movies", {
                    params: {
                        title: this.searchTitle || undefined,
                        genre: this.searchGenre || undefined,
                    },
                });
                this.movies = Array.isArray(response.data?.data) ? response.data.data : [];
            } catch (error) {
                this.errorMessage = "Không thể tải danh sách phim.";
                this.movies = [];
            } finally {
                this.loading = false;
            }
        },
        shortOverview(overview) {
            const text = overview || "Chưa có mô tả cho phim này.";
            if (text.length <= 140) {
                return text;
            }
            return `${text.slice(0, 140)}...`;
        },
        goToDetail(movieId) {
            this.$router.push({ name: "MovieDetail", params: { id: movieId } });
        },
    },
};
</script>

<style scoped>
.movies-page {
    min-height: calc(100vh - 140px);
    background: #f3f6fb;
}

.hero-card,
.filter-card,
.movie-card {
    background: #ffffff;
    border: 1px solid #e3e9f3;
    border-radius: 12px;
}

.hero-card {
    box-shadow: 0 8px 20px rgba(26, 54, 93, 0.08);
}

.hero-card h1 {
    color: #17375e;
    font-size: 1.7rem;
    font-weight: 700;
}

.hero-text {
    color: #4a607c;
    line-height: 1.6;
}

.filter-card {
    box-shadow: 0 6px 14px rgba(26, 54, 93, 0.06);
}

.form-label {
    color: #2f4b6d;
    font-weight: 600;
}

.form-control {
    border-color: #d6dfec;
}

.form-control:focus {
    border-color: #3d7ac2;
    box-shadow: 0 0 0 0.15rem rgba(61, 122, 194, 0.15);
}

.list-title {
    color: #1d3f68;
    font-weight: 700;
}

.movie-card {
    box-shadow: 0 6px 16px rgba(26, 54, 93, 0.07);
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.movie-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 22px rgba(26, 54, 93, 0.11);
}

.movie-title {
    color: #17395f;
    font-weight: 700;
}

.movie-genre {
    font-size: 0.9rem;
    color: #3f5f85;
    font-weight: 600;
}

.movie-overview {
    color: #5c6f89;
    font-size: 0.95rem;
    min-height: 72px;
    line-height: 1.5;
}
</style>
