<template>
    <div class="auth-page py-5">
        <div class="container">
            <div class="auth-card mx-auto p-4">
                <h3 class="mb-3">Đăng nhập</h3>
                <form @submit.prevent="login">
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input v-model="form.email" type="email" class="form-control" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Mật khẩu</label>
                        <input v-model="form.password" type="password" class="form-control" required />
                    </div>

                    <p v-if="errorMessage" class="text-danger mb-3">{{ errorMessage }}</p>

                    <button class="btn btn-primary w-100" type="submit" :disabled="loading">
                        {{ loading ? "Đang xử lý..." : "Đăng nhập" }}
                    </button>
                </form>

                <p class="mt-3 mb-0 text-center">
                    Chưa có tài khoản?
                    <router-link to="/register">Đăng ký</router-link>
                </p>
            </div>
        </div>
    </div>
</template>

<script>
import axios from "axios";

export default {
    name: "Login",
    data() {
        return {
            form: {
                email: "",
                password: "",
            },
            loading: false,
            errorMessage: "",
        };
    },
    methods: {
        async login() {
            this.loading = true;
            this.errorMessage = "";

            try {
                const response = await axios.post("/api/login", this.form);
                const token = response.data?.token;

                if (!token) {
                    this.errorMessage = "Không nhận được token đăng nhập.";
                    return;
                }

                localStorage.setItem("token", token);
                axios.defaults.headers.common["Authorization"] = `Bearer ${token}`;
                this.$emit("auth-changed");
                this.$router.push("/dashboard");
            } catch (error) {
                this.errorMessage = error.response?.data?.message || "Đăng nhập thất bại.";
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
    max-width: 420px;
    background: #fff;
    border: 1px solid #e3e9f3;
    border-radius: 12px;
    box-shadow: 0 8px 20px rgba(26, 54, 93, 0.08);
}
</style>
