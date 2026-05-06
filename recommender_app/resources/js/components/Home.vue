<template>
    <div class="home-wrap py-5">
        <div class="container">
            <div class="recommend-shell mx-auto p-4 p-md-5">
                <div class="text-center mb-4">
                    <h2 class="title mb-2">🎬 Hệ thống Gợi ý Phim</h2>
                    <p class="subtitle mb-0">Chọn phim bạn vừa xem để nhận danh sách đề xuất tương tự.</p>
                </div>

                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-8">
                        <label class="form-label form-label-custom">Tên phim trong hệ thống</label>
                        <select v-model="selectedTitle" class="form-select form-select-lg select-custom" :disabled="loadingMovies || loading">
                            <option value="" disabled>
                                {{ loadingMovies ? 'Đang tải danh sách phim...' : 'Vui lòng chọn phim' }}
                            </option>
                            <option v-for="title in movieTitles" :key="title" :value="title">
                                {{ title }}
                            </option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <button
                            @click="fetchRecommendations"
                            class="btn btn-primary btn-lg w-100 btn-recommend"
                            :disabled="loading || loadingMovies || !selectedTitle"
                        >
                            {{ loading ? 'Đang tính toán...' : 'Gợi ý ngay' }}
                        </button>
                    </div>
                </div>

                <p v-if="errorMessage" class="text-danger mt-3 mb-0">{{ errorMessage }}</p>

                <div v-if="recommendations.length > 0" class="mt-5">
                    <h4 class="result-title mb-3">Phim có nội dung tương tự bạn sẽ thích</h4>
                    <div class="row g-3">
                        <div v-for="movie in recommendations" :key="movie.movie_id || movie.id || movie.title" class="col-12 col-md-6 col-lg-4">
                            <div class="card h-100 movie-card border-0 shadow-sm">
                                <div class="card-body">
                                    <h5 class="card-title mb-2">{{ movie.title }}</h5>
                                    <p class="card-text mb-0">{{ formatGenre(movie) }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    data() {
        return {
            selectedTitle: '',
            movieTitles: [],
            recommendations: [],
            loading: false,
            loadingMovies: false,
            errorMessage: ''
        };
    },
    mounted() {
        this.fetchMovieTitles();
    },
    methods: {
        async fetchMovieTitles() {
            this.loadingMovies = true;
            this.errorMessage = '';

            try {
                const response = await axios.get('/api/movies/recommend', {
                    params: { list: 1 }
                });

                const titles = Array.isArray(response.data?.data) ? response.data.data : [];
                this.movieTitles = titles;
                this.selectedTitle = titles[0] || '';
            } catch (error) {
                this.errorMessage = 'Không tải được danh sách phim từ hệ thống.';
            } finally {
                this.loadingMovies = false;
            }
        },
        async fetchRecommendations() {
            if (!this.selectedTitle) {
                this.errorMessage = 'Vui lòng chọn phim trước khi gợi ý.';
                return;
            }

            this.loading = true;
            this.errorMessage = '';

            try {
                const response = await axios.get('/api/movies/recommend', {
                    params: { title: this.selectedTitle }
                });
                this.recommendations = Array.isArray(response.data?.data) ? response.data.data : [];
            } catch (error) {
                this.errorMessage = 'Lỗi kết nối hệ thống AI!';
            } finally {
                this.loading = false;
            }
        },
        formatGenre(movie) {
            if (typeof movie.genre === 'string' && movie.genre.trim()) {
                return movie.genre;
            }

            if (Array.isArray(movie.genres) && movie.genres.length) {
                return movie.genres.map((genre) => genre?.name).filter(Boolean).join(', ');
            }

            return 'Chưa cập nhật thể loại';
        }
    }
};
</script>

<style scoped>
.home-wrap {
    min-height: 100vh;
    background: linear-gradient(145deg, #f8fbff 0%, #eef3ff 60%, #e7f7f7 100%);
}

.recommend-shell {
    max-width: 980px;
    border-radius: 20px;
    background: #ffffff;
    box-shadow: 0 16px 38px rgba(23, 45, 100, 0.08);
}

.title {
    font-weight: 700;
    color: #113366;
}

.subtitle {
    color: #5d6d8a;
}

.form-label-custom {
    font-weight: 600;
    color: #334b73;
}

.select-custom {
    border-radius: 12px;
    border-color: #d7e2f1;
}

.select-custom:focus {
    border-color: #4a89dc;
    box-shadow: 0 0 0 0.2rem rgba(74, 137, 220, 0.2);
}

.btn-recommend {
    border-radius: 12px;
    font-weight: 600;
}

.result-title {
    color: #20385f;
    font-weight: 700;
}

.movie-card {
    border-radius: 14px;
    background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
}

.movie-card .card-title {
    font-weight: 700;
    color: #1d3557;
}

.movie-card .card-text {
    color: #6c7f9d;
}
</style>
