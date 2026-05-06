<template>
    <div class="auth-page py-5">
        <div class="container">
            <div class="auth-card mx-auto p-4">
                <h3 class="mb-3">Đăng ký</h3>
                <form @submit.prevent="register">
                    <div class="mb-3">
                        <label class="form-label">Họ tên</label>
                        <input v-model="form.name" type="text" class="form-control" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input v-model="form.email" type="email" class="form-control" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Mật khẩu</label>
                        <input v-model="form.password" type="password" class="form-control" required minlength="8" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Xác nhận mật khẩu</label>
                        <input v-model="form.password_confirmation" type="password" class="form-control" required minlength="8" />
                    </div>

                    <p v-if="errorMessage" class="text-danger mb-3">{{ errorMessage }}</p>

                    <button class="btn btn-primary w-100" type="submit" :disabled="loading">
                        {{ loading ? "Đang xử lý..." : "Tạo tài khoản" }}
                    </button>
                </form>

                <p class="mt-3 mb-0 text-center">
                    Đã có tài khoản?
                    <router-link to="/login">Đăng nhập</router-link>
                </p>
            </div>
        </div>
    </div>
</template>

<script>
import axios from "axios";

export default {
    name: "Register",
    data() {
        return {
            form: {
                name: "",
                email: "",
                password: "",
                password_confirmation: "",
            },
            loading: false,
            errorMessage: "",
        };
    },
    methods: {
        async register() {
            this.loading = true;
            this.errorMessage = "";

            try {
                await axios.post("/api/register", this.form);
                this.$router.push("/login");
            } catch (error) {
                const message = error.response?.data?.message;
                const fieldErrors = error.response?.data?.errors;

                if (fieldErrors) {
                    this.errorMessage = Object.values(fieldErrors).flat().join(" ");
                } else {
                    this.errorMessage = message || "Đăng ký thất bại.";
                }
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>

<style scoped>
.auth-page {
    background: #f3f6fb;
    min-height: calc(100vh - 140px);
}

.auth-card {
    max-width: 460px;
    background: #fff;
    border: 1px solid #e3e9f3;
    border-radius: 12px;
    box-shadow: 0 8px 20px rgba(26, 54, 93, 0.08);
}
</style>
