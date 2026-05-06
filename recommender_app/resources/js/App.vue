<template>
    <div id="app">
        <nav class="navbar navbar-expand-lg navbar-dark nav-custom shadow-sm">
            <div class="container">
                <h1 class="navbar-brand fw-bold" to="/">
                    AI Movie Recommender Demo
                </h1>

                <div class="d-flex gap-2">
                    <router-link to="/" class="btn btn-outline-light btn-sm">Trang phim</router-link>
                    <template v-if="!isLoggedIn">
                        <router-link to="/login" class="btn btn-outline-light btn-sm">Đăng nhập</router-link>
                        <router-link to="/register" class="btn btn-light btn-sm">Đăng ký</router-link>
                    </template>
                    <template v-else>
                        <router-link to="/dashboard" class="btn btn-outline-light btn-sm">Dashboard</router-link>
                        <button class="btn btn-light btn-sm" @click="logout">Đăng xuất</button>
                    </template>
                </div>
            </div>
        </nav>

        <router-view @auth-changed="refreshAuth" />

        <footer class="text-center mt-5 text-muted pb-3">
            <small>Đồ án Trí tuệ nhân tạo - Content-Based Filtering (TF-IDF + Cosine Similarity)</small>
        </footer>
    </div>
</template>

<script>
import axios from "axios";

export default {
    name: "App",
    data() {
        return {
            isLoggedIn: false,
        };
    },
    mounted() {
        this.refreshAuth();
        window.addEventListener("focus", this.refreshAuth);
    },
    beforeUnmount() {
        window.removeEventListener("focus", this.refreshAuth);
    },
    methods: {
        refreshAuth() {
            this.isLoggedIn = !!localStorage.getItem("token");
        },
        async logout() {
            try {
                await axios.post("/api/logout");
            } catch (error) {
                // Ignore network/token errors and clear local state anyway.
            } finally {
                localStorage.removeItem("token");
                delete axios.defaults.headers.common["Authorization"];
                this.refreshAuth();
                this.$router.push("/");
            }
        },
    },
};
</script>

<style>
body {
    background-color: #f8f9fa;
    font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
}

#app {
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

.nav-custom {
    background: white;
}
</style>
