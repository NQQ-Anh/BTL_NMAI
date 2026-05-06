import { createRouter, createWebHistory } from "vue-router";
import MoviesList from "./components/MoviesList.vue";
import MovieDetail from "./components/MovieDetail.vue";
import Login from "./components/Login.vue";
import Register from "./components/Register.vue";
import Dashboard from "./components/Dashboard.vue";
import Booking from "./components/Booking.vue";
import Payment from "./components/Payment.vue";

const routes = [
    { path: "/", component: MoviesList, name: "MoviesList" },
    { path: "/movies/:id", component: MovieDetail, name: "MovieDetail" },
    { path: "/login", component: Login },
    { path: "/register", component: Register },
    { path: "/dashboard", component: Dashboard, meta: { requiresAuth: true } },
    {
        path: "/booking/:movieId",
        name: "Booking",
        component: Booking,
        props: true,
        meta: { requiresAuth: true },
    },
    {
        path: "/payment/:bookingId",
        name: "Payment",
        component: Payment,
        props: true,
        meta: { requiresAuth: true },
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

// Navigation guard for auth
router.beforeEach((to, from, next) => {
    if (to.meta.requiresAuth) {
        // Check if user is logged in (you can use a store or localStorage)
        const token = localStorage.getItem("token");
        if (!token) {
            next("/login");
        } else {
            next();
        }
    } else {
        next();
    }
});

export default router;
