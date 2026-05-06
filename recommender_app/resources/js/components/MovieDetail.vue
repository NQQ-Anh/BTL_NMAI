<template>
    <div class="detail-page py-4 py-md-5">
        <div class="container">
            <button class="btn btn-link px-0 mb-3" @click="$router.push('/')">← Quay lại danh sách phim</button>

            <div v-if="loadingMovie" class="text-muted">Đang tải thông tin phim...</div>
            <p v-else-if="errorMessage" class="text-danger">{{ errorMessage }}</p>

            <div v-else-if="movie" class="movie-info-card p-4 p-md-5 mb-4">
                <h2 class="mb-2">{{ movie.title }}</h2>
                <p class="mb-2"><strong>Thể loại:</strong> {{ movie.genres_text || movie.genres?.join(", ") || "N/A" }}</p>
                <p class="mb-2"><strong>Năm phát hành:</strong> {{ movie.release_year || "N/A" }}</p>
                <p class="mb-3"><strong>Nội dung:</strong> {{ movie.overview || "Chưa có mô tả." }}</p>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary" :disabled="loadingInsights" @click="loadInsights">
                        {{ loadingInsights ? "Đang phân tích..." : "Xem gợi ý phim" }}
                    </button>
                    <button class="btn btn-outline-primary" @click="goToBooking">Đặt vé</button>
                </div>
            </div>

            <div v-if="movie && (recommendations.length || tfidfTerms.length || similarities.length)">
                <div class="explain-card p-3 p-md-4 mb-4">
                    <h5 class="mb-2">Giải thích thuật toán</h5>
                    <p class="mb-0">
                        Hệ thống sử dụng TF-IDF để biến nội dung phim thành vector đặc trưng. Sau đó dùng cosine similarity
                        để đo độ tương đồng giữa các phim. Phim có điểm cosine similarity càng cao thì càng được đề xuất.
                    </p>
                </div>

                <div class="row g-4">
                    <div class="col-12 col-lg-6">
                        <div class="panel-card h-100 p-3 p-md-4">
                            <h5 class="mb-3">Top phim gợi ý</h5>
                            <div v-if="recommendations.length">
                                <div v-for="item in recommendations" :key="`${item.rank}-${item.movie?.id || item.movie?.title}`" class="rec-item">
                                    <div>
                                        <strong>#{{ item.rank }} {{ item.movie?.title }}</strong>
                                        <p class="mb-0 text-muted small">
                                            Score: {{ toPercent(item.cosine_score) }} ({{ formatScore(item.cosine_score) }})
                                        </p>
                                    </div>
                                    <button
                                        v-if="item.movie?.id"
                                        class="btn btn-sm btn-outline-primary"
                                        @click="goToMovie(item.movie.id)"
                                    >
                                        Xem
                                    </button>
                                </div>
                            </div>
                            <p v-else class="text-muted mb-0">Chưa có dữ liệu gợi ý.</p>
                        </div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="panel-card h-100 p-3 p-md-4">
                            <h5 class="mb-3">Top TF-IDF terms</h5>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Term</th>
                                            <th class="text-end">TF-IDF</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="item in tfidfTerms" :key="`${item.rank}-${item.term}`">
                                            <td>{{ item.rank }}</td>
                                            <td>{{ item.term }}</td>
                                            <td class="text-end">{{ formatScore(item.tfidf_value) }}</td>
                                        </tr>
                                        <tr v-if="!tfidfTerms.length">
                                            <td colspan="3" class="text-muted">Chưa có dữ liệu TF-IDF.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="panel-card p-3 p-md-4 mt-4">
                    <h5 class="mb-3">Bảng cosine similarity</h5>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Rank</th>
                                    <th>Tên phim</th>
                                    <th class="text-end">Cosine score</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in similarities" :key="`${item.rank}-${item.movie_id}`">
                                    <td>{{ item.rank }}</td>
                                    <td>{{ item.movie_title }}</td>
                                    <td class="text-end">{{ formatScore(item.cosine_score) }}</td>
                                </tr>
                                <tr v-if="!similarities.length">
                                    <td colspan="3" class="text-muted">Chưa có dữ liệu cosine similarity.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import axios from "axios";

export default {
    name: "MovieDetail",
    data() {
        return {
            movie: null,
            recommendations: [],
            tfidfTerms: [],
            similarities: [],
            loadingMovie: false,
            loadingInsights: false,
            errorMessage: "",
        };
    },
    mounted() {
        this.fetchMovie();
    },
    watch: {
        "$route.params.id"() {
            this.fetchMovie();
        },
    },
    methods: {
        async fetchMovie() {
            this.loadingMovie = true;
            this.errorMessage = "";
            this.movie = null;
            this.recommendations = [];
            this.tfidfTerms = [];
            this.similarities = [];

            try {
                const response = await axios.get(`/api/movies/${this.$route.params.id}`);
                this.movie = response.data?.data || null;
            } catch (error) {
                this.errorMessage = "Không tìm thấy thông tin phim.";
            } finally {
                this.loadingMovie = false;
            }
        },
        async loadInsights() {
            if (!this.movie?.id) {
                return;
            }

            this.loadingInsights = true;

            try {
                const [recommendResponse, tfidfResponse, similaritiesResponse] = await Promise.all([
                    axios.get(`/api/movies/${this.movie.id}/recommendations`, { params: { top: 5 } }),
                    axios.get(`/api/movies/${this.movie.id}/tfidf`, { params: { top: 20 } }),
                    axios.get(`/api/movies/${this.movie.id}/similarities`, { params: { limit: 20 } }),
                ]);

                this.recommendations = Array.isArray(recommendResponse.data?.data) ? recommendResponse.data.data : [];
                this.tfidfTerms = Array.isArray(tfidfResponse.data?.data) ? tfidfResponse.data.data : [];
                this.similarities = Array.isArray(similaritiesResponse.data?.data) ? similaritiesResponse.data.data : [];
            } catch (error) {
                this.errorMessage = "Không thể tải dữ liệu đánh giá thuật toán.";
            } finally {
                this.loadingInsights = false;
            }
        },
        formatScore(value) {
            const num = Number(value || 0);
            return num.toFixed(6);
        },
        toPercent(value) {
            const num = Number(value || 0) * 100;
            return `${num.toFixed(2)}%`;
        },
        goToMovie(movieId) {
            this.$router.push({ name: "MovieDetail", params: { id: movieId } });
        },
        goToBooking() {
            if (!this.movie?.id) {
                return;
            }
            if (!localStorage.getItem("token")) {
                this.$router.push("/login");
                return;
            }
            this.$router.push({ name: "Booking", params: { movieId: this.movie.id } });
        },
    },
};
</script>

<style scoped>
.detail-page {
    min-height: calc(100vh - 140px);
    background: #f3f6fb;
}

.movie-info-card,
.panel-card,
.explain-card {
    background: #ffffff;
    border: 1px solid #e3e9f3;
    border-radius: 12px;
    box-shadow: 0 8px 20px rgba(26, 54, 93, 0.08);
}

.movie-info-card h2 {
    color: #17375e;
    font-weight: 700;
}

.explain-card p {
    color: #4a607c;
    line-height: 1.6;
}

.panel-card h5 {
    color: #1d3f68;
    font-weight: 700;
}

.table thead th {
    border-bottom: 1px solid #d6dfec;
    color: #355277;
    font-weight: 600;
}

.table tbody td {
    color: #4c607a;
}

.rec-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px dashed #d7e1ef;
}

.rec-item:last-child {
    border-bottom: 0;
}
</style>
