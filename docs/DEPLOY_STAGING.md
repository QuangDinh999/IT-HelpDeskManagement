# Deploy bản demo Vercel, Render và Supabase

`Helpdesk CI` kiểm tra PHPUnit, React và image Laravel trên mỗi push lên `quangdh` hoặc PR có nhánh đích là `quangdh`. Job deploy chạy khi push lên `quangdh` hoặc chọn nhánh `quangdh` trong **Actions → Helpdesk CI → Run workflow**, sau khi cả ba job đạt và biến repository `STAGING_DEPLOY_ENABLED` bằng `true`. Lượt chạy thủ công và push dùng cùng nhóm để tránh hai lần deploy chạy cùng lúc. PR không dùng secret deploy.

Render phục vụ API từ `BackEnd-LV/Dockerfile`. Vercel phục vụ React từ `FrontEnd-RJ`. Trình duyệt gửi API và file Word trực tiếp đến Render. Laravel nối Supabase bằng PostgreSQL TLS, dùng xác thực JWT của ứng dụng và quản lý bảng qua migration.

## 1. Supabase

1. Tạo project riêng cho demo. Chọn vùng gần Render. Nếu chọn Singapore cho Supabase, dùng Singapore cho Render khi vùng đó có sẵn.
2. Trong SQL Editor, chạy phần chuẩn bị schema và extension một lần.

   ```sql
   create schema if not exists helpdesk;
   create schema if not exists extensions;
   create extension if not exists vector with schema extensions;

   select n.nspname as vector_schema
   from pg_extension e
   join pg_namespace n on n.oid = e.extnamespace
   where e.extname = 'vector';
   ```

   Nếu kết quả là `extensions`, dùng `DB_SEARCH_PATH=helpdesk,extensions`. Nếu extension đã được cài trong `public`, dùng `helpdesk,public`. Schema `helpdesk` đứng đầu để bảng của Laravel được tạo vào đó.
3. Mở **Connect**, chọn **Session pooler** cổng `5432` và lưu chuỗi kết nối. Thay phần mật khẩu, mã hóa ký tự dành riêng nếu dùng URL, rồi nhập trực tiếp vào Render. Data API có thể tắt vì Laravel truy cập qua PostgreSQL.

[Kết nối Laravel với Supabase](https://supabase.com/docs/guides/getting-started/quickstarts/laravel) · [pgvector](https://supabase.com/docs/guides/database/extensions/pgvector) · [Data API](https://supabase.com/docs/guides/api/securing-your-api#disable-the-data-api)

## 2. Vercel

Tạo project demo với **Root Directory** `FrontEnd-RJ` và **Framework** Vite. GitHub Actions có thể phát hành thẳng vào project Vercel qua CLI. Nếu dùng Git integration, đặt **Production Branch** thành `quangdh`. `FrontEnd-RJ/vercel.json` định nghĩa lệnh build, thư mục `dist` và tắt Git auto-deploy.

Ghi lại URL HTTPS cố định, `VERCEL_ORG_ID` và `VERCEL_PROJECT_ID`. Dùng môi trường Production của **project demo** để gắn URL cố định. Pipeline truyền `VITE_API_BASE_URL` từ `STAGING_API_ORIGIN` khi build. Frontend chỉ nhận địa chỉ API công khai.

[Thiết lập Vercel với GitHub Actions](https://vercel.com/docs/git/external-pipelines) · [Root Directory trong monorepo](https://vercel.com/docs/monorepos)

## 3. Render

Kết nối GitHub và chọn repository `IT-HelpDeskManagement`. Tạo Web Service với các thiết lập sau.

| Thiết lập | Giá trị |
|---|---|
| Runtime | Docker |
| Branch | `quangdh` |
| Root Directory | `BackEnd-LV` |
| Dockerfile Path và Docker Build Context | `./Dockerfile` và `.` tính từ Root Directory |
| Auto-Deploy | Off |
| Health Check Path | `/up` |

Với **Render Free**, đặt **Docker Command** như sau cho lần khởi tạo database demo. Laravel chạy migration, tạo dữ liệu mẫu và lập chỉ mục RAG trước khi mở Apache. PostgreSQL dùng khóa theo session để các lần khởi động đồng thời không chạy migration chồng nhau. Nếu khởi tạo lỗi, container dừng và `/up` chưa sẵn sàng.

```bash
/usr/local/bin/start-helpdesk-staging --seed-demo
```

Sau khi tạo xong admin và dữ liệu mẫu, bỏ `--seed-demo` khỏi Docker Command để các lần khởi động sau chỉ chạy migration. Có thể xóa `HELPDESK_ADMIN_PASSWORD` khỏi Render sau khi đã tạo tài khoản vì Laravel xác thực bằng mật khẩu đã băm trong database. Dockerfile lắng nghe cổng Render cấp qua `PORT`, giữ document root ở `public/` và cấu hình PHP upload tối đa 10 MiB. [Docker trên Render](https://render.com/docs/docker) · [Giới hạn của Render Free](https://render.com/docs/free)

Nhập biến môi trường trực tiếp trên Render. Giữ nguyên `APP_KEY` và `JWT_SECRET` giữa các lần deploy để phiên demo tiếp tục hợp lệ.

| Biến | Giá trị |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `staging`, `false` |
| `APP_URL` | Origin HTTPS của Render, ví dụ `https://helpdesk-api-demo.onrender.com` |
| `FRONTEND_URL` | Origin HTTPS cố định của Vercel, không có `/` cuối |
| `APP_KEY`, `JWT_SECRET` | Tạo riêng cho demo. Dùng `php artisan key:generate --show` để lấy `APP_KEY`. JWT secret cần ít nhất 32 byte. |
| `DB_CONNECTION`, `DB_URL`, `DB_SSLMODE` | `pgsql`, chuỗi Session pooler chứa thông tin đăng nhập, `require` |
| `DB_SEARCH_PATH` | `helpdesk,extensions` hoặc giá trị đã đối chiếu bên Supabase |
| `LOG_CHANNEL`, `RAG_MODE`, `QUEUE_CONNECTION` | `stderr`, `search`, `sync` cho bản demo |
| `HELPDESK_ADMIN_PASSWORD` | Mật khẩu riêng cho admin demo lúc khởi tạo database |

Với gói trả phí, có thể dùng **Pre-Deploy Command** `php artisan migrate --force --no-interaction`. Sau lượt deploy đầu tiên, khởi tạo dữ liệu qua shell của service. [Pre-deploy trên Render](https://render.com/docs/deploys#pre-deploy-command)

```bash
php artisan db:seed --force --no-interaction
php artisan db:seed --class=KnowledgeDemoSeeder --force --no-interaction
php artisan rag:index --sync --no-interaction
```

Tạo một nhân viên riêng cho smoke test bằng tài khoản admin qua giao diện sau khi Vercel có bản đầu hoặc qua API quản lý tài khoản của Laravel. Trong lần deploy có kiểm tra đầu tiên, có thể dùng tài khoản `admin` vừa tạo rồi đổi `SMOKE_LOGIN` và `SMOKE_PASSWORD` sang nhân viên riêng sau đó. Câu hỏi thử là VPN 809 trên Windows, có nguồn trong dữ liệu đã seed. Tạo tài khoản demo và ticket cho buổi trình bày qua chức năng quản trị và tạo ticket hiện có. `HelpdeskDemoSeeder` chỉ dành cho local hoặc testing.

## 4. GitHub Actions

Trong repository, tạo environment **`staging`**, giới hạn nhánh deploy là `quangdh` nếu gói GitHub của repo hỗ trợ. Thêm các mục sau cho environment.

| Loại | Tên | Giá trị |
|---|---|---|
| Variable | `RENDER_SERVICE_ID` | ID Web Service Render dạng `srv-…` |
| Variable | `VERCEL_ORG_ID`, `VERCEL_PROJECT_ID` | ID của project demo Vercel |
| Variable | `STAGING_API_ORIGIN`, `STAGING_WEB_ORIGIN` | Hai origin HTTPS cố định, không có path hoặc `/` cuối |
| Secret | `RENDER_API_KEY` | Khóa có quyền tạo và đọc deploy của service demo |
| Secret | `VERCEL_TOKEN` | Token deploy project demo |
| Secret | `SMOKE_LOGIN`, `SMOKE_PASSWORD` | Tài khoản staging có quyền mở Trợ lý IT và đọc bài mẫu đã công bố |

Thêm **repository variable** `STAGING_DEPLOY_ENABLED=true` sau khi các mục trên hoàn tất. Mật khẩu database và khóa ứng dụng ở Render Environment. GitHub chỉ dùng token deploy và thông tin tài khoản smoke test.

### Thiết lập cho project demo hiện tại

Mở [environment staging trên GitHub](https://github.com/QuangDinh999/IT-HelpDeskManagement/settings/environments/31742781551/edit). Các variable công khai dùng cho bản demo này như sau.

| Variable | Giá trị |
|---|---|
| `RENDER_SERVICE_ID` | `srv-dcls29ss728c7382h3m0` |
| `STAGING_API_ORIGIN` | `https://it-helpdesk-api-quangdh.onrender.com` |
| `STAGING_WEB_ORIGIN` | `https://it-helpdesk-quangdh.vercel.app` |
| `VERCEL_ORG_ID` | `team_PwyXC4sc0SLhONeZoQxhtzJk` |
| `VERCEL_PROJECT_ID` | `prj_Q3sGn9WjOvZ3KJYWVRtR0fRSMgpN` |

Trong **Environment secrets**, bấm **Add environment secret** cho từng mục.

1. Tạo `RENDER_API_KEY` từ [Render Account Settings](https://dashboard.render.com/u/settings?add-api-key=). Đặt tên `helpdesk-quangdh-cd`, chọn **My Workspace**, cấp quyền **Services → Read** và **Deploys → Run**. Dán giá trị vào secret cùng tên trên GitHub. [Hướng dẫn quyền API key Render](https://render.com/docs/api-keys#deploys)
2. Tạo `VERCEL_TOKEN` từ [Vercel Tokens](https://vercel.com/account/settings/tokens). Đặt tên `helpdesk-quangdh-cd`, chọn workspace **IT-HelpdeskManagement** và giới hạn project **it-helpdesk-demo** khi giao diện hỗ trợ. Dán giá trị vào secret cùng tên trên GitHub. [Hướng dẫn Vercel với CI](https://vercel.com/docs/git/external-pipelines)
3. Đặt `SMOKE_LOGIN=admin` và `SMOKE_PASSWORD` bằng mật khẩu admin đã kiểm tra đăng nhập thành công trên bản demo. `HELPDESK_ADMIN_PASSWORD` dùng để tạo tài khoản lần đầu. Khi thay mật khẩu tài khoản qua ứng dụng, cập nhật `SMOKE_PASSWORD` cho khớp.

Sau khi đủ bốn secret, bật repository variable `STAGING_DEPLOY_ENABLED=true` trong **Settings → Secrets and variables → Actions → Variables**. Vào **Actions → Helpdesk CI → Run workflow**, chọn `quangdh` và chạy. Lượt chạy này kiểm thử lại commit đã chọn trước khi deploy. Đối chiếu cả bốn job thành công, Summary ghi đúng SHA và `/release.json` trên domain demo có cùng SHA. Các lần push tiếp theo lên `quangdh` chạy cùng luồng tự động.

Giữ **Root Directory** của project Vercel là `FrontEnd-RJ`, framework **Vite**. CI build từ source và đọc `FrontEnd-RJ/vercel.json`. Gói ZIP phục vụ deploy thủ công có cấu hình riêng cho các file đã build.

Mỗi lượt push đã qua CI build gói Vercel trước. Nếu gói build đạt, GitHub gửi SHA sang Render, đợi đúng commit là `live` và chạy smoke API gồm `/up`, CORS, đăng nhập, `/auth/me`, danh sách ticket, RAG và đăng xuất. Tiếp đó GitHub phát hành gói Vercel và đọc `/release.json` ở địa chỉ demo để đối chiếu SHA. Kết quả ghi trong Summary của GitHub Actions.

Nếu job deploy thất bại sau khi Render đã `live`, xem bước nào hỏng và kiểm tra hai dashboard trước khi thử lại. Hai dịch vụ có lịch sử deploy riêng. Khi cần rollback một bản có migration, kiểm tra phiên bản schema còn tương thích với code cũ. Ưu tiên migration tương thích ngược để frontend đang phục vụ vẫn gọi được backend trong lúc phát hành.
