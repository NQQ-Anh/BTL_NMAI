<template>
    <div class="dashboard-page py-4 py-md-5">
        <div class="container">
            <div class="header-card p-4 mb-4">
                <h3 class="mb-1">Xin chào, {{ user.name || "User" }}</h3>
                <p class="mb-0 text-muted">Gợi ý phim dựa trên lịch sử đặt vé đã thanh toán của bạn.</p>
            </div>

            <div class="panel-card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">Lịch sử đặt vé</h5>
                    <button class="btn btn-sm btn-outline-primary" @click="loadData">Làm mới</button>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Phim</th>
                                <th>Suất chiếu</th>
                                <th>Ghế</th>
                                <th>Tổng tiền</th>
                                <th>Booking</th>
                                <th>Payment</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(booking, index) in bookings" :key="booking.id">
                                <td>{{ index + 1 }}</td>
                                <td>{{ booking.movie?.title || "N/A" }}</td>
                                <td>{{ booking.show_time }}</td>
                                <td>{{ booking.seats }}</td>
                                <td>{{ formatCurrency(booking.total_price) }}</td>
                                <td>{{ booking.status }}</td>
                                <td>{{ booking.payment?.status || "pending" }}</td>
                                <td>
                                    <button
                                        v-if="booking.status !== 'confirmed'"
                                        class="btn btn-sm btn-outline-primary"
                                        @click="goToPayment(booking.id)"
                                    >
                                        Thanh toán
                                    </button>
                                    <span v-else class="text-success">Đã thanh toán</span>
                                </td>
                            </tr>
                            <tr v-if="!bookings.length">
                                <td colspan="8" class="text-muted">Chưa có booking nào.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">Gợi ý theo phim đã đặt vé + thanh toán</h5>
                    <button class="btn btn-sm btn-primary" :disabled="loadingRecommendations" @click="loadRecommendations">
                        {{ loadingRecommendations ? "Đang gợi ý..." : "Lấy gợi ý" }}
                    </button>
                </div>

                <p v-if="recommendationMessage" class="text-muted small mb-3">{{ recommendationMessage }}</p>

                <div v-if="recommendations.length">
                    <div v-for="item in recommendations" :key="`${item.rank}-${item.movie?.id}`" class="rec-item">
                        <div class="rec-content">
                            <strong>#{{ item.rank }} {{ item.movie?.title }}</strong>
                            <div v-if="item.cosine_score !== null" class="small text-muted">Cosine: {{ formatScore(item.cosine_score) }}</div>
                            <div class="small"><strong>Genres:</strong> {{ formatGenres(item.movie) }}</div>
                            <div class="small text-muted rec-overview">{{ shortOverview(item.movie?.overview) }}</div>
                        </div>
                        <button class="btn btn-sm btn-outline-primary" @click="bookMovie(item.movie)">Đặt vé</button>
                    </div>
                </div>
                <p v-else class="text-muted mb-0">Chưa có dữ liệu gợi ý.</p>
            </div>

            <p v-if="errorMessage" class="text-danger mt-3 mb-0">{{ errorMessage }}</p>
        </div>
    </div>
</template>

<script>
import axios from "axios";

export default {
    name: "Dashboard",
    data() {
        return {
            user: {},
            bookings: [],
            recommendations: [],
            recommendationMessage: "",
            loadingRecommendations: false,
            errorMessage: "",
        };
    },
    async mounted() {
        await this.loadData();
    },
    methods: {
        async loadData() {
            this.errorMessage = "";
            try {
                const [userRes, bookingRes] = await Promise.all([
                    axios.get("/api/user"),
                    axios.get("/api/bookings"),
                ]);

                this.user = userRes.data?.data || {};
                this.bookings = Array.isArray(bookingRes.data?.data) ? bookingRes.data.data : [];
                await this.loadRecommendations();
            } catch (error) {
                this.errorMessage = "Không thể tải dữ liệu dashboard.";
                if (error.response?.status === 401) {
                    this.$router.push("/login");
                }
            }
        },
        async loadRecommendations() {
            this.loadingRecommendations = true;
            this.recommendationMessage = "";

            try {
                const response = await axios.get("/api/movies/dashboard-recommendations");
                const rawData = Array.isArray(response.data?.data) ? response.data.data : [];
                const source = response.data?.meta?.source || "";
                const reason = response.data?.meta?.reason || "";

                this.recommendations = rawData
                    .map((entry, index) => {
                        if (entry && entry.movie) {
                            return {
                                rank: entry.rank || index + 1,
                                cosine_score: typeof entry.cosine_score === "number" ? entry.cosine_score : null,
                                movie: entry.movie,
                            };
                        }

                        return {
                            rank: index + 1,
                            cosine_score: null,
                            movie: entry,
                        };
                    })
                    .filter((item) => item.movie && item.movie.id);

                if (source === "random_fallback") {
                    this.recommendationMessage = reason || "Chưa có đủ lịch sử thanh toán, hệ thống hiển thị phim ngẫu nhiên.";
                } else if (source === "paid_bookings_profile") {
                    this.recommendationMessage = "Kết quả dựa trên hồ sơ từ các phim đã đặt vé và thanh toán.";
                } else if (source === "paid_booking_item_to_item") {
                    this.recommendationMessage = "Kết quả dựa trên phim đã thanh toán gần nhất (item-to-item).";
                }
            } catch (error) {
                this.errorMessage = "Không thể tải gợi ý theo lịch sử thanh toán.";
            } finally {
                this.loadingRecommendations = false;
            }
        },
        bookMovie(movie) {
            if (!movie?.id) {
                return;
            }
            this.$router.push({ name: "Booking", params: { movieId: movie.id } });
        },
        goToPayment(bookingId) {
            this.$router.push({ name: "Payment", params: { bookingId } });
        },
        formatScore(value) {
            return Number(value || 0).toFixed(6);
        },
        formatGenres(movie) {
            if (!movie) {
                return "N/A";
            }
            if (typeof movie.genres_text === "string" && movie.genres_text.trim()) {
                return movie.genres_text;
            }
            if (Array.isArray(movie.genres) && movie.genres.length) {
                return movie.genres.join(", ");
            }
            return "N/A";
        },
        shortOverview(value) {
            const text = (value || "").trim();
            if (!text) {
                return "Chưa có mô tả.";
            }
            return text.length > 180 ? `${text.slice(0, 180)}...` : text;
        },
        formatCurrency(value) {
            return Number(value || 0).toLocaleString("vi-VN") + " đ";
        },
    },
};
</script>

<style scoped>
.dashboard-page {
    min-height: calc(100vh - 140px);
    background: #f3f6fb;
}

.header-card,
.panel-card {
    background: #fff;
    border: 1px solid #e3e9f3;
    border-radius: 12px;
    box-shadow: 0 8px 20px rgba(26, 54, 93, 0.08);
}

.header-card h3 {
    color: #17375e;
    font-weight: 700;
}

.table thead th {
    color: #355277;
    font-weight: 600;
    border-bottom: 1px solid #d6dfec;
}

.rec-item {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px dashed #d7e1ef;
}

.rec-content {
    flex: 1;
}

.rec-overview {
    line-height: 1.4;
}

.rec-item:last-child {
    border-bottom: 0;
}
</style>
