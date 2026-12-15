# Đặc tả API IT Helpdesk Management System

Tài liệu này mô tả hợp đồng của 32 endpoint chính trong mục 11 của README, đối chiếu với mô hình dữ liệu ở mục 10 và phân quyền ở mục 4, mục 13.

Phiên bản hiện tại triển khai 30 endpoint ở mục 2–6, hai endpoint Trợ lý IT và năm endpoint nhập/duyệt Word dành cho admin, tổng cộng 37 endpoint. Hợp đồng hỏi đáp, cấu hình và tải Word nằm ở mục 4, mục 8, mục 9 của [đặc tả chatbot RAG](CHATBOT_RAG.md). Mở `/docs` trong môi trường local để thử trực tiếp. [OpenAPI](../BackEnd-LV/docs/openapi.yaml)

Backend nhận các trường API cho phép ghi, áp dụng quyền và quy tắc nghiệp vụ, rồi dùng ràng buộc PostgreSQL cho dữ liệu bắt buộc, mã duy nhất và khóa ngoại. Lỗi từ cơ sở dữ liệu trả `422`. Danh sách giới hạn kích thước trang và dùng cột hoặc hướng sắp xếp mặc định nếu tùy chọn tương ứng không được hỗ trợ.

Tên trường JSON, các giá trị mặc định, giới hạn phân trang và chi tiết response chưa được README chốt được đề xuất thống nhất trong tài liệu này. Các endpoint bổ sung ngoài README được đặt riêng ở cuối tài liệu.

Theo quyết định nghiệp vụ đã thống nhất, ticket kết thúc ở `COMPLETED` hoặc `CANCELLED`. Trạng thái chờ người gửi là `WAITING_FOR_USER`. Cột `resolved_at` lưu thời điểm hoàn tất và ánh xạ thành `resolvedAt`. Cột `closed_at` còn trong migration và để null trong MVP. Sơ đồ chuyển trạng thái nằm ở mục 6 của [README](../README.md).

## 1. Quy ước chung

| Nội dung | Đặc tả |
|---|---|
| Base URL | `/api/v1` |
| Định dạng dữ liệu | `Content-Type: application/json`, `Accept: application/json` |
| Xác thực | `Authorization: Bearer <accessToken>` cho tất cả endpoint, ngoại trừ đăng nhập và refresh. |
| Vai trò | `E`: EMPLOYEE, `T`: TECHNICIAN, `A`: ADMIN. Một tài khoản có thể có nhiều vai trò. |
| Tài khoản hoạt động | Request đã xác thực vẫn phải kiểm tra `is_active`; token của tài khoản bị vô hiệu hóa không được tiếp tục sử dụng. |
| Tên trường JSON | camelCase; ví dụ `departmentId`, `isActive`, `ticketCode`. Database vẫn dùng snake_case. |
| ID | Số nguyên dương; `{id}` là path parameter bắt buộc. |
| Thời gian | ISO 8601 kèm múi giờ; ví dụ `2026-11-10T09:00:00+07:00`. |
| Phân trang | `page` bắt đầu từ 0 theo ví dụ trong README. Đề xuất mặc định `page=0`, `size=20`, giới hạn `size` từ 1 đến 100. |
| Sắp xếp | `sort=field,direction`, `direction` là `asc` hoặc `desc`; chỉ nhận trường thuộc danh sách cho phép của từng endpoint. |
| Cập nhật một phần | `PATCH` chỉ thay đổi trường được gửi và được phép; các trường không gửi được giữ nguyên. |
| Dữ liệu nhạy cảm | Không trả `passwordHash`, `tokenHash`; không trả ghi chú nội bộ cho người chỉ có quyền Employee. |
| Người thực hiện | Backend lấy requester, author, actor và người dùng hiện tại từ JWT; không nhận danh tính người thao tác tùy ý từ client. |
| Lưu lịch sử | Tạo ticket, đổi thông tin quan trọng, trạng thái và người phụ trách phải ghi history cùng transaction. |

## 2. Đặc tả nhóm xác thực

Các tên `login`, `accessToken`, `refreshToken`, `tokenType`, `expiresIn` và các trường đổi mật khẩu bên dưới là schema đề xuất; README mới quy định mục đích của các endpoint.

| Mã | Chức năng | Method và endpoint | Quyền | Request | Response thành công | Lỗi nghiệp vụ chính |
|---|---|---|---|---|---|---|
| AUTH-01 | Đăng nhập | `POST /auth/login` | Công khai | Body: `login`, `password` bắt buộc. `login` nhận username hoặc email. | `200`: `accessToken`, `refreshToken`, `tokenType`, `expiresIn`, `user`. | `401 INVALID_CREDENTIALS`: tài khoản hoặc mật khẩu sai; `403 ACCOUNT_DISABLED`: tài khoản bị khóa; `422 VALIDATION_ERROR`. |
| AUTH-02 | Làm mới phiên | `POST /auth/refresh` | Không cần access token; cần refresh token hợp lệ | Body: `refreshToken` bắt buộc. | `200`: access token mới và refresh token mới; token cũ bị thu hồi. | `401 INVALID_REFRESH_TOKEN`: không hợp lệ, hết hạn hoặc đã thu hồi; `403 ACCOUNT_DISABLED`; `422`. |
| AUTH-03 | Đăng xuất phiên hiện tại | `POST /auth/logout` | E, T, A | Body: `refreshToken` bắt buộc, phải thuộc người đang đăng nhập. | `200`: `data.message`; phiên hiện tại được thu hồi. | `403`: token thuộc người khác; `422`: thiếu token. Token của chính người dùng đã thu hồi được xử lý như đăng xuất thành công. |
| AUTH-04 | Đăng xuất toàn bộ phiên | `POST /auth/logout-all` | E, T, A | Không có body bắt buộc. | `200`: `data.message`; thu hồi tất cả refresh token của người dùng. | Áp dụng lỗi xác thực chung. |
| AUTH-05 | Lấy hồ sơ hiện tại | `GET /auth/me` | E, T, A | Không có body. | `200`: một `User` gồm phòng ban và danh sách vai trò. | Áp dụng lỗi xác thực chung. |
| AUTH-06 | Đổi mật khẩu | `PUT /auth/change-password` | E, T, A | Body: `currentPassword`, `newPassword`. | `200`: `data.message`, thu hồi toàn bộ refresh token. | `422 INVALID_PASSWORD`: mật khẩu hiện tại sai hoặc mật khẩu mới không thể băm. |

Backend băm mật khẩu bằng Laravel Hash và chỉ lưu hash của refresh token. Mật khẩu tài khoản cần có nội dung và dùng tối đa 72 byte. `expiresIn` là thời gian sống của access token tính bằng giây. Các lỗi đăng nhập dùng cùng mã cho tài khoản không tồn tại và mật khẩu sai.

## 3. Đặc tả nhóm ticket

Quyền theo phạm vi: E xem ticket do mình tạo; T xem ticket được giao, do mình tạo hoặc nằm trong phạm vi hỗ trợ được Policy cho phép; A xem toàn hệ thống. Quyền đọc không tự động đồng nghĩa với quyền cập nhật hoặc phân công.

| Mã | Chức năng | Method và endpoint | Quyền | Request | Response thành công | Lỗi nghiệp vụ chính |
|---|---|---|---|---|---|---|
| TKT-01 | Tạo ticket | `POST /tickets` | E, A; T không có quyền (ADMIN được ưu tiên nếu nhiều vai trò) | Body bắt buộc: `title`, `description`, `categoryId`, `priority`. | `201`: một `Ticket`; backend sinh `ticketCode`, lấy requester từ JWT, đặt `status=NEW`, `assignee=null`. | `403`: technician; `422`: thiếu dữ liệu, danh mục không tồn tại/ngừng sử dụng, priority không hợp lệ. |
| TKT-02 | Danh sách ticket | `GET /tickets` | E, T, A theo phạm vi | Query: `keyword`, `status`, `priority`, `categoryId`, `assigneeId`, `createdFrom`, `createdTo`, `page`, `size`, `sort`. | `200`: danh sách `Ticket` và `page`; không có dữ liệu trả `data: []`. | `422`: bộ lọc, khoảng ngày hoặc sắp xếp không hợp lệ. |
| TKT-11 | Số bình luận chưa đọc theo lô | `GET /tickets/comment-updates` | E, T, A theo phạm vi | Query `readAfter[ticketId]=commentId`, từ 1 đến 100 ticket; ID dương và mốc đọc không âm là chuỗi tối đa 18 chữ số, dùng `0` nếu chưa đọc. | `200`: `data: [{ticketId, unreadCount}]`, chỉ gồm ticket được phép xem, bỏ qua ticket không tồn tại/ngoài quyền. Đếm tin của người khác sau mốc, ghi chú nội bộ chỉ tính khi có quyền hỗ trợ. Không đánh dấu đã đọc. | `401`; `403`; `422`. |
| TKT-03 | Chi tiết ticket | `GET /tickets/{id}` | E, T, A theo phạm vi | Path: `id`. | `200`: một `Ticket` và tóm tắt requester, assignee, category. Comments và history tải bằng API riêng. | `403 ACCESS_DENIED`; `404 TICKET_NOT_FOUND`. |
| TKT-04 | Cập nhật ticket | `PATCH /tickets/{id}` | E là chủ ticket ở NEW/ASSIGNED; A; T không có quyền sửa thông tin (kể cả ticket do mình tạo), tài khoản có ADMIN được ưu tiên quyền admin | Body từng phần: `title`, `description`, `categoryId`, `priority`, `dueAt`; quyền sửa từng trường được mô tả dưới bảng. | `200`: một `Ticket` đã cập nhật; ghi lịch sử thay đổi quan trọng. | `403`; `404`; `409 TICKET_NOT_EDITABLE`; `422`. |
| TKT-05 | Chuyển trạng thái, hoàn tất hoặc hủy | `PATCH /tickets/{id}/status` | T, A theo Policy; E chỉ hủy ticket của mình khi được phép | Body: `status` bắt buộc; `reason` bắt buộc nếu `status=CANCELLED`. | `200`: một `Ticket` với trạng thái mới; lưu lịch sử và mốc thời gian liên quan. | `403`; `404`; `409 INVALID_STATUS_TRANSITION`; `422`. |
| TKT-06 | Phân công hoặc chuyển giao | `PATCH /tickets/{id}/assignee` | A; T tự nhận/chuyển giao khi Policy cho phép | Body: `assigneeId` bắt buộc; nhận ID kỹ thuật viên hoặc `null` nếu được phép hủy phân công. | `200`: một `Ticket` với assignee mới; ghi lịch sử; phân công từ `NEW` chuyển sang `ASSIGNED`. | `403`; `404`; `409 TICKET_NOT_EDITABLE`; `422 INVALID_ASSIGNEE`. |
| TKT-12 | Người nhận bàn giao | `GET /tickets/{id}/assignees` | A hoặc T đang phụ trách ticket đang hoạt động | Query `page`, `size`, `keyword` theo tên, `sort` id/fullName (mặc định fullName,asc). | `200`: trang `{id, fullName, department: {id, name}}` của kỹ thuật viên đang hoạt động, loại trừ người đang phụ trách. Không trả email, điện thoại hay dữ liệu quản trị. Không có người phù hợp trả `data: []`. | `401`; `403`; `404`; `409` ticket đã kết thúc. |
| TKT-07 | Gửi phản hồi hoặc ghi chú | `POST /tickets/{id}/comments` | E, T, A có quyền tham gia ticket | Body: `content` bắt buộc; `isInternal` tùy chọn, mặc định `false`. | `201`: một `TicketComment`. | `403`: Employee gửi ghi chú nội bộ; `404`; `409 TICKET_NOT_EDITABLE`; `422`. |
| TKT-08 | Danh sách trao đổi | `GET /tickets/{id}/comments` | E, T, A theo phạm vi | Query: `page`, `size`, `sort`, tùy chọn `readAfterId` là chuỗi ID nguyên không âm (tối đa 18 chữ số), lần đầu dùng `0`. Mặc định `sort=createdAt,asc`; giao diện dùng `id,desc`. | `200`: danh sách `TicketComment` và `page`; ghi chú nội bộ bị loại bỏ khỏi truy vấn dành cho Employee. Khi có `readAfterId`, trả thêm `sync` gồm `latestId`, `unreadCount` toàn bộ tin sau mốc của người khác theo quyền xem, `canReadInternal` và `ticket` hiện tại. | `403`; `404`; `422`. |
| TKT-09 | Lịch sử xử lý | `GET /tickets/{id}/history` | E, T, A theo phạm vi | Query: `page`, `size`, `sort`. Đề xuất mặc định `sort=createdAt,asc`. | `200`: danh sách `TicketHistory` và `page`. | `403`; `404`; `422`. |

### 3.1. Trường đầu vào ticket

| Trường | Kiểu | Quy tắc |
|---|---|---|
| `title` | string | Bắt buộc khi tạo; không rỗng; tối đa 200 ký tự. |
| `description` | string | Bắt buộc khi tạo; không rỗng. |
| `categoryId` | integer | Danh mục tồn tại và đang hoạt động khi tạo/chọn lại danh mục. |
| `priority` | string | Một trong `LOW`, `MEDIUM`, `HIGH`, `URGENT`. |
| `dueAt` | datetime hoặc null | Chỉ A được phép điều chỉnh trên ticket đang hoạt động. |
| `status` | string | Chỉ gửi qua endpoint `/status`; thuộc tập trạng thái được thống nhất. |
| `reason` | string | Bắt buộc khi hủy; đề xuất tối đa 500 ký tự và lưu vào mô tả lịch sử. |
| `assigneeId` | integer hoặc null | Chỉ gửi qua endpoint `/assignee`; người nhận phải hoạt động và có vai trò TECHNICIAN. |
| `content` | string | Nội dung phản hồi. |
| `isInternal` | boolean | `true` chỉ được gửi bởi T/A; không được tin cậy quyền do client khai báo. |

Phân quyền cập nhật: E chỉ sửa tiêu đề, mô tả, danh mục và mức ưu tiên của ticket do mình tạo ở `NEW`/`ASSIGNED`; chỉ admin được nâng lên URGENT. T không được tạo ticket hoặc sửa thông tin ticket, vẫn được tự nhận, bàn giao, đổi trạng thái và bình luận theo quyền. Tài khoản có vai trò ADMIN được ưu tiên quyền quản trị. Request cập nhật thông thường không nhận `ticketCode`, `requesterId`, `assigneeId`, `status` hoặc timestamp do hệ thống sinh.

### 3.2. Trạng thái và điều kiện thao tác

| Trạng thái | Ý nghĩa | Quy tắc chuyển trạng thái đề xuất |
|---|---|---|
| `NEW` | Chưa có người xử lý | Phân công sang `ASSIGNED`; người gửi hoặc Admin có thể hủy theo điều kiện. |
| `ASSIGNED` | Đã giao kỹ thuật viên | Kỹ thuật viên bắt đầu sang `IN_PROGRESS`; hủy phân công về `NEW` nếu được phép; có thể hủy theo quyền. |
| `IN_PROGRESS` | Đang xử lý | Chuyển sang `WAITING_FOR_USER`, `COMPLETED` hoặc `CANCELLED` theo quyền. |
| `WAITING_FOR_USER` | Chờ người gửi cung cấp thông tin | Quay lại `IN_PROGRESS` khi tiếp tục xử lý; có thể hủy theo quyền. |
| `COMPLETED` | Xử lý hoàn tất | Trạng thái cuối; không mở lại, không cập nhật và không gửi thêm bình luận. Nếu sự cố còn, tạo ticket mới. |
| `CANCELLED` | Không tiếp tục xử lý | Trạng thái cuối; không cập nhật và không gửi thêm bình luận. |

E chỉ được hủy ticket của mình ở `NEW` hoặc `ASSIGNED`; A có thể hủy ticket chưa ở trạng thái cuối. Quyền hủy của T ở trạng thái đang xử lý phụ thuộc Policy. Việc cho Employee tự chọn `URGENT` vẫn là quyết định mở trong README; đặc tả không mặc định cho phép hoặc cấm khi chưa chốt.

Đề xuất khi Employee gửi phản hồi công khai vào ticket `WAITING_FOR_USER`: backend tự chuyển về `IN_PROGRESS` và ghi history trong cùng transaction. Ghi chú nội bộ không kích hoạt chuyển trạng thái này. Các lần thay đổi trạng thái/phân công đều phải được kiểm tra lại ở thời điểm ghi dữ liệu.

Ticket và lịch sử không có endpoint xóa cứng trong nhóm API README. Lịch sử chỉ do backend ghi khi phát sinh nghiệp vụ, không có API sửa/xóa lịch sử.

## 4. Đặc tả nhóm người dùng và vai trò

| Mã | Chức năng | Method và endpoint | Quyền | Request | Response thành công | Lỗi nghiệp vụ chính |
|---|---|---|---|---|---|---|
| USR-01 | Danh sách người dùng | `GET /users` | A | Query đề xuất: `keyword`, `departmentId`, `roleId`, `isActive`, `page`, `size`, `sort`. | `200`: danh sách `User` và `page`. | `422`: bộ lọc không hợp lệ. |
| USR-02 | Tạo người dùng | `POST /users` | A | Body: `username`, `email`, `password`, `fullName`, `departmentId`, `roleIds` bắt buộc; `phone` tùy chọn. | `201`: một `User`; tài khoản mặc định hoạt động; mật khẩu được băm. | `422`: trùng username/email, phòng ban/vai trò không hợp lệ, danh sách role rỗng. |
| USR-03 | Chi tiết người dùng | `GET /users/{id}` | A | Path: `id`. | `200`: một `User` cùng phòng ban và các vai trò. | `404 USER_NOT_FOUND`. |
| USR-04 | Cập nhật người dùng | `PATCH /users/{id}` | A | Body từng phần: `username`, `email`, `fullName`, `phone`, `departmentId`. | `200`: một `User` đã cập nhật. | `404`; `422`: trùng username/email hoặc dữ liệu không hợp lệ. |
| USR-05 | Vô hiệu hóa/kích hoạt | `PATCH /users/{id}/status` | A | Body: `isActive` boolean bắt buộc. | `200`: một `User`; khi vô hiệu hóa, thu hồi toàn bộ refresh token và từ chối request tiếp theo của tài khoản đó. | `404`; `409`: không đáp ứng điều kiện quản trị; `422`. |
| USR-06 | Thay thế danh sách vai trò | `PUT /users/{id}/roles` | A | Body: `roleIds` là mảng ID vai trò với ít nhất một phần tử. | `200`: một `User` với danh sách vai trò mới. | `404`, `409` nếu bỏ vai trò của admin hoạt động cuối cùng, `422` nếu vai trò không tồn tại hoặc mảng rỗng. |
| ROL-01 | Danh sách vai trò | `GET /roles` | A | Không có body. | `200`: danh sách `Role` của hệ thống. | Áp dụng lỗi xác thực/phân quyền chung. |

### 4.1. Trường đầu vào người dùng

| Trường | Kiểu | Quy tắc |
|---|---|---|
| `username` | string | Bắt buộc khi tạo; tối đa 50 ký tự; duy nhất. Khi cập nhật, bỏ qua chính tài khoản hiện tại trong kiểm tra trùng. |
| `email` | string | Bắt buộc khi tạo; email hợp lệ; tối đa 150 ký tự; duy nhất. |
| `password` | string | Bắt buộc khi tạo, tối đa 72 byte. Đổi mật khẩu qua endpoint xác thực. |
| `fullName` | string | Bắt buộc khi tạo; tối đa 150 ký tự. |
| `phone` | string hoặc null | Tối đa 20 ký tự. |
| `departmentId` | integer | Bắt buộc khi tạo. Phòng ban phải tồn tại. |
| `roleIds` | array of integer | Bắt buộc khi tạo và khi thay thế vai trò với ít nhất một ID hợp lệ. ID lặp được gộp khi lưu. |
| `isActive` | boolean | Gửi qua endpoint `/users/{id}/status`. Vô hiệu hóa bằng `is_active=false`, không xóa bản ghi tài khoản. |

Các tên vai trò `EMPLOYEE`, `TECHNICIAN`, `ADMIN` là cố định trong MVP. Không đặc tả API tạo, đổi tên hoặc xóa role trong phạm vi README.

## 5. Đặc tả nhóm phòng ban

| Mã | Chức năng | Method và endpoint | Quyền | Request | Response thành công | Lỗi nghiệp vụ chính |
|---|---|---|---|---|---|---|
| DEP-01 | Danh sách phòng ban | `GET /departments` | A | Query đề xuất: `keyword`, `isActive`, `page`, `size`, `sort`. | `200`: danh sách `Department` và `page`. | `422`: bộ lọc không hợp lệ. |
| DEP-02 | Tạo phòng ban | `POST /departments` | A | Body: `code`, `name` bắt buộc; `description`, `isActive` tùy chọn. | `201`: một `Department`. | `422`: mã trùng, thiếu tên hoặc dữ liệu không hợp lệ. |
| DEP-03 | Chi tiết phòng ban | `GET /departments/{id}` | A | Path: `id`. | `200`: một `Department`. | `404 DEPARTMENT_NOT_FOUND`. |
| DEP-04 | Cập nhật phòng ban | `PATCH /departments/{id}` | A | Body từng phần: `code`, `name`, `description`, `isActive`. | `200`: một `Department` đã cập nhật. | `404`; `422`: mã bị trùng hoặc dữ liệu không hợp lệ. |

| Trường | Kiểu | Quy tắc |
|---|---|---|
| `code` | string | Bắt buộc khi tạo; tối đa 30 ký tự; duy nhất. |
| `name` | string | Bắt buộc khi tạo; tối đa 150 ký tự. |
| `description` | string hoặc null | Không bắt buộc. |
| `isActive` | boolean | Đề xuất mặc định `true` khi tạo. Ngừng hoạt động không làm mất quan hệ với người dùng hiện có. |

## 6. Đặc tả nhóm danh mục

| Mã | Chức năng | Method và endpoint | Quyền | Request | Response thành công | Lỗi nghiệp vụ chính |
|---|---|---|---|---|---|---|
| CAT-01 | Danh sách danh mục | `GET /categories` | A quản trị; đề xuất E/T được đọc danh mục hoạt động để tạo ticket | Query đề xuất: `keyword`, `isActive`, `page`, `size`, `sort`. | `200`: danh sách `Category` và `page`. | `403`: E/T yêu cầu dữ liệu ngoài phạm vi; `422`. |
| CAT-02 | Tạo danh mục | `POST /categories` | A | Body: `code`, `name` bắt buộc; `description`, `isActive` tùy chọn. | `201`: một `Category`. | `422`: mã trùng hoặc dữ liệu không hợp lệ. |

| Trường | Kiểu | Quy tắc |
|---|---|---|
| `code` | string | Bắt buộc khi tạo; tối đa 30 ký tự; duy nhất. |
| `name` | string | Bắt buộc khi tạo; tối đa 120 ký tự. |
| `description` | string hoặc null | Không bắt buộc. |
| `isActive` | boolean | Đề xuất mặc định `true`. Danh mục ngừng hoạt động không được chọn khi tạo/chọn lại danh mục ticket. |

Quyền đọc danh mục của E/T là đề xuất bổ sung cần thiết cho form tạo ticket. API không được chỉ dựa vào bộ lọc `isActive` do frontend gửi; backend phải tự áp dụng phạm vi đọc theo vai trò.

## 7. Đặc tả nhóm dashboard và báo cáo

Các tên trường response thống kê là đề xuất. Số liệu luôn được tính sau khi áp dụng quyền truy cập; không truy vấn toàn bộ rồi chỉ ẩn kết quả ở frontend.

| Mã | Chức năng | Method và endpoint | Quyền | Request | Response thành công | Lỗi nghiệp vụ chính |
|---|---|---|---|---|---|---|
| DSH-01 | Tổng quan dashboard | `GET /dashboard/summary` | E, T, A theo phạm vi | Query đề xuất: `from`, `to`. | `200`: `totalTickets`, `newTickets`, `assignedTickets`, `inProgressTickets`, `waitingForUserTickets`, `completedTickets`, `cancelledTickets`, `overdueTickets`. | `422`: khoảng thời gian không hợp lệ. |
| DSH-02 | Ticket theo trạng thái | `GET /dashboard/tickets-by-status` | E, T, A theo phạm vi | Query đề xuất: `from`, `to`. | `200`: danh sách `{status, count}`. | `422`. |
| DSH-03 | Ticket theo danh mục | `GET /dashboard/tickets-by-category` | E, T, A theo phạm vi | Query đề xuất: `from`, `to`. | `200`: danh sách `{categoryId, categoryName, count}`. | `422`. |
| DSH-04 | Hiệu suất kỹ thuật viên | `GET /dashboard/technician-performance` | A xem toàn hệ thống; T chỉ bản thân | Query đề xuất: `from`, `to`, `technicianId` (A được chọn). | `200`: danh sách `{technicianId, fullName, assignedCount, completedCount, overdueCount, averageFirstResponseMinutes, averageResolutionMinutes}`. | `403`: xem hiệu suất ngoài quyền; `422`. |

Đề xuất thống nhất bộ lọc `from/to` theo thời điểm tạo ticket và tính số liệu của nhóm ticket đó tại thời điểm truy vấn. `overdueTickets`/`overdueCount` chỉ đếm ticket chưa hoàn tất/chưa hủy có `dueAt` nhỏ hơn thời điểm hiện tại. Thời gian phản hồi tính từ `createdAt` đến `firstRespondedAt`; thời gian xử lý tính từ `createdAt` đến `resolvedAt` của ticket hoàn tất. Chưa có mẫu thời gian hợp lệ thì giá trị trung bình là `null`, không phải 0.

## 8. Cấu trúc dữ liệu trả về

Các cấu trúc dưới đây là hợp đồng JSON đề xuất dựa trên schema README. API Resource chịu trách nhiệm ánh xạ và chỉ công khai các trường được phép.

| Đối tượng | Các trường công khai |
|---|---|
| `User` | `id`, `username`, `email`, `fullName`, `phone`, `isActive`, `lastLoginAt`, `department: {id, code, name}`, `roles: [{id, name}]`, `createdAt`, `updatedAt`. |
| `Role` | `id`, `name`, `description`. |
| `Department` | `id`, `code`, `name`, `description`, `isActive`, `createdAt`, `updatedAt`. |
| `Category` | `id`, `code`, `name`, `description`, `isActive`, `createdAt`, `updatedAt`. |
| `Ticket` | `id`, `ticketCode`, `title`, `description`, `status`, `priority`, `requester: {id, fullName}`, `assignee: {id, fullName}` hoặc `null`, `category: {id, code, name}`, `firstRespondedAt`, `resolvedAt`, `dueAt`, `createdAt`, `updatedAt`. |
| `TicketComment` | `id`, `ticketId`, `author: {id, fullName}`, `content`, `isInternal`, `createdAt`, `updatedAt`; chỉ trả bản ghi được phép xem. |
| `TicketHistory` | `id`, `ticketId`, `actor: {id, fullName}` hoặc `null`, `action`, `fieldName`, `oldValue`, `newValue`, `description`, `createdAt`. |

Backend không dùng nguyên `UserResource` quản trị để nhúng người gửi/người xử lý vào ticket. Chỉ nhúng thông tin tóm tắt để tránh lộ email, số điện thoại và trạng thái tài khoản ngoài nhu cầu nghiệp vụ. Các giá trị lịch sử cũng phải được lọc nếu chứa trường mà người gọi không được xem.

### 8.1. Response một đối tượng

```json
{
  "data": {
    "id": 101,
    "ticketCode": "HD-2026-000101",
    "title": "Không kết nối được máy in",
    "status": "NEW",
    "priority": "MEDIUM"
  },
  "timestamp": "2026-11-10T09:00:00+07:00"
}
```

Ví dụ trên rút gọn các trường để minh họa envelope; đối tượng đầy đủ tuân theo bảng schema.

### 8.2. Response danh sách có phân trang

```json
{
  "data": [
    {
      "id": 101,
      "ticketCode": "HD-2026-000101",
      "title": "Không kết nối được máy in",
      "status": "NEW",
      "priority": "MEDIUM"
    }
  ],
  "page": {
    "number": 0,
    "size": 20,
    "totalElements": 1,
    "totalPages": 1
  },
  "timestamp": "2026-11-10T09:00:00+07:00"
}
```

Các danh sách không phân trang như ba vai trò cố định và các nhóm thống kê chỉ trả `data` dạng mảng cùng `timestamp`.

### 8.3. Response lỗi

```json
{
  "status": 422,
  "code": "VALIDATION_ERROR",
  "message": "Dữ liệu không hợp lệ",
  "errors": [
    {
      "field": "title",
      "message": "Tiêu đề không được để trống"
    }
  ],
  "path": "/api/v1/tickets",
  "timestamp": "2026-11-10T09:00:00+07:00"
}
```

Lỗi validation trả `422`. Request không đọc được, chẳng hạn JSON sai cú pháp, trả `400`.

## 9. Mã HTTP và lỗi dùng chung

Mọi endpoint cần xác thực đều có thể trả `401` khi access token không hợp lệ/hết hạn, `403` khi tài khoản bị khóa hoặc thiếu quyền, và `500` khi có lỗi nội bộ ngoài dự kiến. Bảng endpoint phía trên chỉ nhấn mạnh các lỗi liên quan trực tiếp đến nghiệp vụ của endpoint đó.

| HTTP | Mã/nhóm lỗi | Ý nghĩa |
|---|---|---|
| `200` | Thành công | Đọc, cập nhật hoặc thực hiện thao tác thành công. |
| `201` | Created | Tạo tài nguyên thành công. |
| `204` | No Content | Xóa thành công trong endpoint bổ sung; không có response body. |
| `400` | `BAD_REQUEST` | JSON hoặc cấu trúc request không đọc được. |
| `401` | `UNAUTHENTICATED`, `INVALID_CREDENTIALS`, `INVALID_REFRESH_TOKEN` | Không xác thực được người gọi hoặc token. |
| `403` | `ACCESS_DENIED`, `ACCOUNT_DISABLED` | Đã xác định tài khoản nhưng không được thực hiện thao tác. |
| `404` | `*_NOT_FOUND` | Không tìm thấy tài nguyên theo ID. |
| `409` | `INVALID_STATUS_TRANSITION`, `TICKET_NOT_EDITABLE`, `DEPARTMENT_IN_USE` | Xung đột với trạng thái hoặc dữ liệu liên quan. |
| `422` | `VALIDATION_ERROR`, `INVALID_ASSIGNEE` | Request đọc được nhưng dữ liệu không đáp ứng quy tắc. |
| `500` | `INTERNAL_SERVER_ERROR` | Lỗi nội bộ; không trả stack trace hoặc secret cho client. |

## 10. Endpoint bổ sung đề xuất ngoài danh sách README

Các endpoint sau phục vụ chức năng đã thảo luận nhưng chưa được liệt kê trong mục 11 README; không tính vào 32 endpoint ở trên.

| Mã | Chức năng | Method và endpoint | Quyền | Request | Thành công | Điều kiện/lỗi chính |
|---|---|---|---|---|---|---|
| EXT-01 | Cập nhật hồ sơ của mình | `PATCH /auth/me` | E, T, A | Body từng phần: `fullName`, `email`, `phone`. | `200`: `User` hiện tại. | Không cho tự đổi phòng ban, vai trò hoặc trạng thái; email duy nhất; dữ liệu sai trả `422`. |
| EXT-02 | Chi tiết danh mục | `GET /categories/{id}` | A | Path: `id`. | `200`: `Category`. | Không tồn tại trả `404`. |
| EXT-03 | Cập nhật danh mục | `PATCH /categories/{id}` | A | Body từng phần: `code`, `name`, `description`, `isActive`. | `200`: `Category` đã cập nhật. | Mã duy nhất; ngừng hoạt động vẫn giữ ticket liên quan; lỗi `404/422`. |
| EXT-04 | Xóa cứng phòng ban chưa được sử dụng | `DELETE /departments/{id}` | A | Path: `id`. | `204`, không body. | Theo yêu cầu đã thống nhất: chỉ xóa khi không còn người dùng, kể cả người dùng đã vô hiệu hóa. Có liên kết trả `409 DEPARTMENT_IN_USE`; không tồn tại trả `404`. |

Không bổ sung API tạo/xóa refresh token dưới dạng tài nguyên độc lập. Vòng đời token được quản lý qua nhóm xác thực; không có API công khai đọc token hash.
