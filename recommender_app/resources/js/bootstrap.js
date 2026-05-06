import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const apiBaseUrl = import.meta.env.VITE_API_BASE_URL;
if (apiBaseUrl) {
    window.axios.defaults.baseURL = apiBaseUrl;
} else if (window.location.port === "5173") {
    // Fallback for running Vue dev server directly.
    window.axios.defaults.baseURL = "http://127.0.0.1:8000";
}

const token = localStorage.getItem('token');
if (token) {
    window.axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
}
