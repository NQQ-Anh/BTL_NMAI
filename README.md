# BTL-NMAI - Movie Recommendation Demo (Content-Based Filtering)

Demo hệ gợi ý phim dùng:
- Backend: Laravel
- Frontend: Vue 3
- Database: MySQL (`film`)
- Preprocessing/ML: Python (TF-IDF + Cosine Similarity)

## Mục tiêu demo

Hệ thống cho phép:
- Xem danh sách phim, tìm kiếm theo tên/thể loại
- Xem chi tiết phim
- Đăng ký, đăng nhập, đặt vé và thanh toán vé
- Xem top phim gợi ý theo content-based filtering
- Xem top TF-IDF terms của phim
- Xem bảng cosine similarity với các phim còn lại
- Gợi ý theo 2 nhóm:
  - Nhóm 1 (Item-to-Item): top sản phẩm/phim tương đồng với sản phẩm đang xem
  - Nhóm 2 (User Profile-Based): top sản phẩm/phim gần nhất với vector hồ sơ người dùng

## Cấu trúc thư mục chính

```text
BTL-NMAI/
├─ python/
│  ├─ preprocess_movies.py
│  ├─ recommender.py
│  ├─ dataset/movies.csv
│  └─ output/
│     ├─ movies_processed.csv
│     ├─ tfidf_matrix.csv
│     ├─ cosine_similarity.csv
│     ├─ movie_recommendations.csv
│     ├─ recommendation_reliability.csv
│     └─ recommendation_reliability_summary.csv
├─ recommender_app/
│  ├─ app/
│  ├─ database/
│  ├─ resources/js/components/
│  └─ routes/
├─ main.py
└─ recommender.py
```

## Yêu cầu môi trường

- PHP >= 8.2
- Composer
- Node.js >= 18
- MySQL
- Python >= 3.10

Python packages cần có:
- pandas
- scikit-learn
- sqlalchemy
- pymysql
- underthesea

## Chuẩn bị database

Cập nhật `recommender_app/.env`:
- `DB_CONNECTION=mysql`
- `DB_HOST=127.0.0.1`
- `DB_PORT=3306`
- `DB_DATABASE=film`
- `DB_USERNAME=...`
- `DB_PASSWORD=...`

## Cài đặt Laravel + Vue

```bash
cd recommender_app
composer install
npm install
php artisan key:generate
php artisan migrate
php artisan db:seed
```

Seeder mặc định đọc dữ liệu từ:
1. `python/dataset/movies.csv`
2. fallback `movies_data.txt`

Có thể import lại bằng command:

```bash
php artisan movies:import-csv
```

## Chạy preprocessing Python (đọc trực tiếp từ DB `film`)

Mặc định script đọc dữ liệu **trực tiếp từ MySQL** (không đọc CSV):

```bash
python python/preprocess_movies.py
```

Nếu muốn tắt tách từ tiếng Việt bằng `underthesea`:

```bash
python python/preprocess_movies.py --no-underthesea
```

Script sẽ đọc config DB từ `recommender_app/.env`, truy vấn bảng `movies`, `genres`, `movie_genres`, rồi sinh:
- `python/output/movies_processed.csv`
- `python/output/tfidf_matrix.csv`
- `python/output/cosine_similarity.csv`
- `python/output/movie_recommendations.csv`
- `python/output/recommendation_reliability.csv` (độ tin cậy theo từng phim)
- `python/output/recommendation_reliability_summary.csv` (tổng quan toàn hệ)

## Chạy website

Terminal 1:

```bash
cd recommender_app
php artisan serve
```

Terminal 2:

```bash
cd recommender_app
npm run dev
```

Mở trình duyệt tại URL Laravel (thường là `http://127.0.0.1:8000`).

## API chính cho demo

- `GET /api/movies`
- `GET /api/movies/{id}`
- `GET /api/movies/{id}/recommendations`
- `GET /api/movies/{id}/tfidf`
- `GET /api/movies/{id}/similarities`
- `POST /api/login`
- `POST /api/register`
- `POST /api/logout` (auth)
- `GET /api/user` (auth)
- `GET /api/bookings` (auth)
- `POST /api/bookings` (auth)
- `GET /api/bookings/{id}` (auth)
- `GET /api/payments` (auth)
- `POST /api/payments` (auth)
- `GET /api/payments/{id}` (auth)
- `GET /api/recommendations/item-to-item?movie_id=<id>&top_k=<k>`
- `POST /api/recommendations/user-profile`

## Ghi chú

- Nếu dữ liệu TF-IDF/cosine/recommendation rỗng: chạy lại
  - `python python/preprocess_movies.py`
- Nếu DB trống:
  - `php artisan db:seed`
  - hoặc `php artisan movies:import-csv`
