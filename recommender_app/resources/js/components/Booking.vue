<template>
    <div class="booking-page py-4 py-md-5">
        <div class="container">
            <div class="panel-card p-4 p-md-5 mx-auto">
                <h3 class="mb-3">Đặt vé xem phim</h3>
                <p class="mb-4"><strong>Phim:</strong> {{ movie.title || "Đang tải..." }}</p>

                <form @submit.prevent="submitBooking">
                    <div class="mb-3">
                        <label class="form-label">Suất chiếu</label>
                        <select v-model="booking.show_time" class="form-select" required>
                            <option value="" disabled>-- Chọn suất chiếu --</option>
                            <option v-for="slot in showTimes" :key="slot.value" :value="slot.value">{{ slot.label }}</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Số ghế</label>
                        <input v-model.number="booking.seats" type="number" min="1" class="form-control" required />
                    </div>

                    <p class="mb-3"><strong>Tổng tiền:</strong> {{ formatCurrency(totalPrice) }}</p>
                    <p v-if="errorMessage" class="text-danger">{{ errorMessage }}</p>

                    <div class="d-flex gap-2">
                        <button class="btn btn-primary" type="submit" :disabled="loading">
                            {{ loading ? "Đang đặt vé..." : "Xác nhận đặt vé" }}
                        </button>
                        <button class="btn btn-outline-secondary" type="button" @click="$router.push('/dashboard')">Quay lại</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script>
import axios from "axios";

export default {
    name: "Booking",
    props: ["movieId"],
    data() {
        return {
            movie: {},
            booking: {
                show_time: "",
                seats: 1,
            },
            loading: false,
            errorMessage: "",
            showTimes: [
                { value: "2026-05-05 14:00:00", label: "05/05/2026 14:00" },
                { value: "2026-05-05 18:00:00", label: "05/05/2026 18:00" },
                { value: "2026-05-06 20:00:00", label: "06/05/2026 20:00" },
            ],
        };
    },
    computed: {
        totalPrice() {
            return Number(this.booking.seats || 0) * 50000;
        },
    },
    async mounted() {
        await this.fetchMovie();
    },
    methods: {
        async fetchMovie() {
            try {
                const response = await axios.get(`/api/movies/${this.movieId}`);
                this.movie = response.data?.data || {};
            } catch (error) {
                this.errorMessage = "Không tìm thấy phim.";
            }
        },
        async submitBooking() {
            this.loading = true;
            this.errorMessage = "";

            try {
                const response = await axios.post("/api/bookings", {
                    movie_id: Number(this.movieId),
                    show_time: this.booking.show_time,
                    seats: Number(this.booking.seats),
                    total_price: this.totalPrice,
                });

                const bookingId = response.data?.data?.id;
                if (!bookingId) {
                    this.errorMessage = "Không nhận được mã booking.";
                    return;
                }

                this.$router.push({ name: "Payment", params: { bookingId } });
            } catch (error) {
                if (error.response?.status === 401) {
                    this.$router.push("/login");
                    return;
                }
                this.errorMessage = error.response?.data?.message || "Đặt vé thất bại.";
            } finally {
                this.loading = false;
            }
        },
        formatCurrency(value) {
            return Number(value || 0).toLocaleString("vi-VN") + " đ";
        },
    },
};
</script>

<style scoped>
.booking-page {
    min-height: calc(100vh - 140px);
    background: #f3f6fb;
}

.panel-card {
    max-width: 640px;
    background: #fff;
    border: 1px solid #e3e9f3;
    border-radius: 12px;
    box-shadow: 0 8px 20px rgba(26, 54, 93, 0.08);
}
</style>
