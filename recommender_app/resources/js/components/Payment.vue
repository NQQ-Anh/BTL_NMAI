<template>
    <div class="payment-page py-4 py-md-5">
        <div class="container">
            <div class="panel-card p-4 p-md-5 mx-auto">
                <h3 class="mb-3">Thanh toán</h3>
                <p class="mb-2"><strong>Phim:</strong> {{ booking.movie?.title || "N/A" }}</p>
                <p class="mb-4"><strong>Tổng tiền:</strong> {{ formatCurrency(booking.total_price) }}</p>

                <form @submit.prevent="submitPayment">
                    <div class="mb-3">
                        <label class="form-label">Phương thức thanh toán</label>
                        <select v-model="payment.payment_method" class="form-select" required>
                            <option value="credit_card">Thẻ tín dụng</option>
                            <option value="paypal">PayPal</option>
                            <option value="bank_transfer">Chuyển khoản</option>
                        </select>
                    </div>

                    <p v-if="errorMessage" class="text-danger">{{ errorMessage }}</p>

                    <div class="d-flex gap-2">
                        <button class="btn btn-primary" type="submit" :disabled="loading">
                            {{ loading ? "Đang xử lý..." : "Thanh toán" }}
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
    name: "Payment",
    props: ["bookingId"],
    data() {
        return {
            booking: {},
            payment: {
                payment_method: "credit_card",
            },
            loading: false,
            errorMessage: "",
        };
    },
    async mounted() {
        await this.fetchBooking();
    },
    methods: {
        async fetchBooking() {
            try {
                const response = await axios.get(`/api/bookings/${this.bookingId}`);
                this.booking = response.data?.data || {};
            } catch (error) {
                if (error.response?.status === 401) {
                    this.$router.push("/login");
                    return;
                }
                this.errorMessage = "Không tìm thấy booking.";
            }
        },
        async submitPayment() {
            this.loading = true;
            this.errorMessage = "";

            try {
                await axios.post("/api/payments", {
                    booking_id: Number(this.bookingId),
                    amount: Number(this.booking.total_price || 0),
                    payment_method: this.payment.payment_method,
                });
                this.$router.push("/dashboard");
            } catch (error) {
                if (error.response?.status === 401) {
                    this.$router.push("/login");
                    return;
                }
                this.errorMessage = error.response?.data?.message || "Thanh toán thất bại.";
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
.payment-page {
    min-height: calc(100vh - 140px);
    background: #f3f6fb;
}

.panel-card {
    max-width: 620px;
    background: #fff;
    border: 1px solid #e3e9f3;
    border-radius: 12px;
    box-shadow: 0 8px 20px rgba(26, 54, 93, 0.08);
}
</style>
