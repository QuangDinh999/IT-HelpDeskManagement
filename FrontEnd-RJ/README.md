# IT Helpdesk Management — React

Giao diện React kết nối API Laravel v1, với tài khoản thật do backend cấp.

## Chạy phát triển

Chuẩn bị PostgreSQL, cấu hình Laravel và chạy migration theo [README dự án](../README.md). Để đăng nhập lần đầu, dùng tài khoản quản trị viên đã seed hoặc tài khoản do quản trị viên cấp.

Mở hai terminal từ thư mục gốc:

```powershell
cd BackEnd-LV
php artisan serve --host=127.0.0.1 --port=8000
```

```powershell
cd FrontEnd-RJ
npm ci
npm run dev
```

Mở http://localhost:5173. Vite chuyển `/api/v1` đến `http://127.0.0.1:8000`. Nếu Laravel chạy cổng khác, đặt `HELPDESK_API_TARGET` trong `FrontEnd-RJ/.env.local` rồi khởi động lại Vite.

Bản build dùng đường dẫn API cùng origin theo mặc định. Máy chủ triển khai cần chuyển `/api/v1` về Laravel. Nếu hai ứng dụng khác origin, đặt `VITE_API_BASE_URL` thành URL gốc của API (gồm `/api/v1`) trước khi build và đặt `FRONTEND_URL` ở Laravel thành origin của frontend.

```powershell
npm test
npm run lint
npm run build
```

`npm test` chạy unit test bằng `node:test`, không cần bật Laravel hoặc PostgreSQL. Bao gồm khôi phục/refresh/logout phiên, lỗi API và phân trang, quyền theo vai trò/trạng thái ticket, mốc đọc bình luận và tên tiếng Việt. `fetch`/`sessionStorage` được giả lập. Bộ này chưa kiểm thử React component/DOM; xem [chiến lược kiểm thử](../README.md#17-chiến-lược-kiểm-thử) cho phạm vi backend và frontend.

## Tích hợp API

- Access token và refresh token được giữ trong `sessionStorage` của tab để duy trì đăng nhập khi tải lại trang. Khi khởi động, giao diện xác minh lại tài khoản/quyền qua `GET /auth/me`; nếu access token hết hạn, dùng refresh token để lấy cặp token mới. Giao diện chờ khôi phục xong trước khi mở workspace. Lỗi kết nối có nút thử lại, phiên không hợp lệ được xóa và chuyển về đăng nhập.
- Đăng xuất xóa token đã lưu ngay khi bắt đầu và thu hồi phiên qua API. `npm test` kiểm tra khôi phục phiên, refresh đồng thời, logout và phản hồi đến muộn.
- Giao diện hiển thị các thao tác theo vai trò và trạng thái ticket. Laravel vẫn kiểm tra quyền cho mỗi request.
- Danh sách ticket, công việc, hàng đợi và yêu cầu gần đây hiển thị nhãn số **chưa đọc** cạnh tiêu đề. Số này tự cập nhật theo lô qua `GET /tickets/comment-updates` mỗi 4 giây (15 giây khi tab ẩn), dùng chung mốc đọc với trang chi tiết. Mở danh sách không đánh dấu đã đọc. Xem trao đổi rồi quay lại danh sách sẽ xóa nhãn tương ứng. Khi lỗi mạng, giữ số gần nhất và có nút thử lại. Dòng thông báo chu kỳ cập nhật không hiển thị trong phần trao đổi.
- Chi tiết ticket tự lấy bình luận mới mỗi 4 giây (15 giây khi tab bị ẩn), lấy ngay khi trở lại tab hoặc kết nối mạng. Nút **Tải lại ticket** có số tin chưa đọc, không tính tin do chính mình gửi và ghi chú không có quyền xem. Tin được đánh dấu đã đọc khi đầu danh sách mới nhất hiện trong vùng nhìn của tab đang được chọn, không có hộp thoại che. Nhấn nút tải lại trở về trang bình luận mới nhất và cuộn đến phần trao đổi. Khi đọc trang cũ, giao diện giữ nguyên trang và bản nháp đang gõ. Mốc đã đọc lưu riêng từng tài khoản/ticket trong `sessionStorage` của tab, giữ khi F5; chưa đồng bộ giữa tab hoặc thiết bị. Đây là polling, chưa dùng WebSocket.
- Báo cáo đếm ticket theo trạng thái và phạm vi ngày bằng metadata phân trang của `GET /tickets`. Các route dashboard chuyên biệt đang nằm trong đặc tả.
- Admin và technician đang phụ trách chọn người nhận bằng danh sách thả xuống qua `GET /tickets/{id}/assignees`. Danh sách chỉ gồm kỹ thuật viên đang hoạt động, bỏ người đang phụ trách và chỉ trả ID, tên, phòng ban. Backend kiểm tra lại người nhận khi xác nhận. API quản lý `/users` vẫn chỉ dành cho admin.
- Technician không có nút **Chỉnh sửa**, không mở được biểu mẫu sửa qua URL và bị API từ chối sửa tiêu đề, mô tả, danh mục, ưu tiên, hạn xử lý. Vẫn được bàn giao, chuyển trạng thái, bình luận và ghi chú theo phân công. Tài khoản có vai trò ADMIN giữ quyền sửa.
- Technician không có menu **Trợ lý IT**, **Tạo yêu cầu** và các nút tạo yêu cầu ở tổng quan, danh sách hay ticket đã kết thúc. Truy cập `#/assistant` hoặc `#/tickets/new` hiển thị trang không có quyền; API hỏi chatbot, đọc nguồn và tạo ticket trả 403. Quy tắc này áp dụng cả khi có thêm EMPLOYEE; tài khoản có ADMIN giữ quyền admin.
- Giao diện danh mục hỗ trợ đọc và tạo qua API hiện có. Giao diện phòng ban hỗ trợ đọc, tạo và chỉnh sửa.

## Trợ lý IT

Nhân viên hoặc admin đăng nhập rồi mở `#/assistant` để hỏi đáp và xem nguồn theo quyền. Có thể chuyển mô tả sự cố sang biểu mẫu `#/tickets/new`, sửa và xác nhận trước khi gửi. Technician không sử dụng hai chức năng này. Dữ liệu hội thoại và bản nháp được giữ trong bộ nhớ phiên giao diện.

Chế độ `search` trích nội dung cùng đề mục từ tài liệu đã duyệt, gồm cả file Word tải lên, không ghép các bài khác chủ đề. Giao diện ghi rõ nội dung được trích từ tài liệu. Nhánh AI cần cấu hình `RAG_MODE=openai`, API key và chạy lại chỉ mục ở Laravel. Xem [cấu hình và bài mẫu](../docs/CHATBOT_RAG.md#8-sử-dụng-bản-đã-triển-khai).

Admin mở `#/knowledge` để tải Word `.docx` tối đa 10 MB. Giao diện cho xem trước văn bản, sửa nháp, đặt quyền đọc và duyệt đưa vào kho. Các thao tác quản lý tài liệu được Laravel kiểm tra bằng middleware admin. [Luồng tải và duyệt Word](../docs/CHATBOT_RAG.md#9-tải-word-xem-trước-và-duyệt).
