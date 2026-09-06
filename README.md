# Hệ thống quản lý yêu cầu CNTT - IT Helpdesk Management System

## 1. Tổng quan

IT Helpdesk Management System là ứng dụng web nội bộ hỗ trợ doanh nghiệp tiếp nhận, phân loại, phân công, theo dõi và đánh giá các yêu cầu hỗ trợ công nghệ thông tin (ticket) của nhân viên.

Hệ thống hướng đến việc thay thế quy trình tiếp nhận yêu cầu qua tin nhắn, điện thoại hoặc email rời rạc bằng một quy trình tập trung, có trạng thái rõ ràng, có lịch sử xử lý và có thể thống kê. Qua đó, nhân viên biết yêu cầu của mình đang ở đâu, kỹ thuật viên quản lý được khối lượng công việc, còn quản trị viên có dữ liệu để đánh giá chất lượng hỗ trợ.

Đây là tài liệu định hướng tổng thể của dự án backend Laravel. README mô tả phạm vi nghiệp vụ, kiến trúc, công nghệ, mô hình dữ liệu, API, quy tắc bảo mật, kế hoạch kiểm thử và lộ trình phát triển. Một số nội dung trong tài liệu là thiết kế mục tiêu và sẽ được hiện thực theo từng giai đoạn.

## Mục lục

1. [Tổng quan](#1-tổng-quan)
2. [Trạng thái hiện tại](#2-trạng-thái-hiện-tại)
3. [Xác định đề tài](#3-xác-định-đề-tài)
4. [Đối tượng sử dụng](#4-đối-tượng-sử-dụng)
5. [Phạm vi đề tài](#5-phạm-vi-đề-tài)
6. [Quy trình nghiệp vụ chính](#6-quy-trình-nghiệp-vụ-chính)
7. [Kiến trúc hệ thống](#7-kiến-trúc-hệ-thống)
8. [Cấu trúc thư mục dự kiến](#8-cấu-trúc-thư-mục-dự-kiến)
9. [Công nghệ sử dụng](#9-công-nghệ-sử-dụng)
10. [Thiết kế cơ sở dữ liệu](#10-thiết-kế-cơ-sở-dữ-liệu)
11. [Thiết kế REST API dự kiến](#11-thiết-kế-rest-api-dự-kiến)
12. [Thiết kế frontend](#12-thiết-kế-frontend)
13. [Bảo mật](#13-bảo-mật)
14. [Cấu hình môi trường dự kiến](#14-cấu-hình-môi-trường-dự-kiến)
15. [Hướng dẫn chạy dự án](#15-hướng-dẫn-chạy-dự-án)
16. [Dữ liệu khởi tạo](#16-dữ-liệu-khởi-tạo)
17. [Chiến lược kiểm thử](#17-chiến-lược-kiểm-thử)
18. [Logging và giám sát](#18-logging-và-giám-sát)
19. [Quy ước phát triển](#19-quy-ước-phát-triển)
20. [Lộ trình phát triển](#20-lộ-trình-phát-triển)
21. [Ưu tiên MVP](#21-ưu-tiên-mvp)
22. [Rủi ro kỹ thuật và hướng xử lý](#22-rủi-ro-kỹ-thuật-và-hướng-xử-lý)
23. [Tiêu chí hoàn thành một chức năng](#23-tiêu-chí-hoàn-thành-một-chức-năng)
24. [Các quyết định cần chốt](#24-các-quyết-định-cần-chốt-trước-khi-triển-khai-sâu)
25. [Kết luận](#25-kết-luận)

## 2. Trạng thái hiện tại

Backend đã được khởi tạo bằng **PHP 8.2 và Laravel 12** trực tiếp tại thư mục `BackEnd-LV`. Project hiện là bộ khung Laravel mặc định, đã cài dependency bằng Composer, tạo application key và chưa có mã nguồn nghiệp vụ Helpdesk.

Frontend được giữ nguyên tại thư mục `FrontEnd-RJ`, nằm ngang hàng với `BackEnd-LV`. Frontend sử dụng React JavaScript và Vite, hiện mới là bộ khung giao diện mặc định và chưa cài dependency.

Các thành phần backend đã có:

- PHP 8.2.
- Laravel Framework 12.69.1.
- Eloquent ORM và Query Builder.
- Laravel Validation, Middleware, Policies và Gates.
- Composer để quản lý dependency.
- PHPUnit và Mockery phục vụ kiểm thử.
- Cấu trúc migration, seeder và factory của Laravel.

> **Lưu ý:** Laravel skeleton đang dùng SQLite để kiểm tra khởi tạo. Cơ sở dữ liệu chính thức của dự án vẫn là PostgreSQL và sẽ được cấu hình ở giai đoạn nền tảng. Thư mục Spring Boot cũ `BackEnd-SB` được giữ lại để đối chiếu, nhưng không còn là backend chính thức.

## 3. Xác định đề tài

### 3.1. Tên đề tài

**Xây dựng hệ thống quản lý yêu cầu hỗ trợ công nghệ thông tin trong doanh nghiệp.**

Tên tiếng Anh: **IT Helpdesk Management System**.

### 3.2. Bài toán

Trong doanh nghiệp, nhân viên thường gặp các vấn đề như lỗi máy tính, mất kết nối mạng, không truy cập được phần mềm, yêu cầu cấp tài khoản, cài đặt thiết bị hoặc cần hỗ trợ nghiệp vụ CNTT. Nếu các yêu cầu này được gửi qua nhiều kênh không thống nhất thì dễ xảy ra các vấn đề:

- Yêu cầu bị bỏ sót hoặc xử lý trùng lặp.
- Không xác định được người đang chịu trách nhiệm.
- Nhân viên không biết tiến độ xử lý.
- Khó đánh giá thời gian phản hồi và thời gian hoàn thành.
- Không có lịch sử để tra cứu khi sự cố lặp lại.
- Người quản lý thiếu dữ liệu để đánh giá hiệu suất và chất lượng hỗ trợ.

Hệ thống Helpdesk giải quyết bài toán trên bằng cách chuẩn hóa mỗi yêu cầu thành một ticket, sau đó quản lý ticket theo vòng đời từ lúc được tạo đến khi đóng.

### 3.3. Mục tiêu

- Xây dựng một cổng tiếp nhận yêu cầu CNTT tập trung.
- Chuẩn hóa quy trình tạo, phân công, xử lý và đóng ticket.
- Phân quyền rõ ràng giữa nhân viên, kỹ thuật viên và quản trị viên.
- Lưu lại đầy đủ trao đổi và lịch sử thay đổi của ticket.
- Hỗ trợ tìm kiếm, lọc, sắp xếp và phân trang dữ liệu.
- Cung cấp dashboard và báo cáo phục vụ quản lý.
- Thiết kế hệ thống theo hướng dễ bảo trì, dễ kiểm thử và có thể mở rộng.
- Thể hiện đầy đủ kiến thức về RESTful Web API, kiến trúc Client-Server tách biệt, bảo mật và cơ sở dữ liệu quan hệ.

## 4. Đối tượng sử dụng

### 4.1. Nhân viên - EMPLOYEE

Là người gửi yêu cầu hỗ trợ.

- Đăng nhập và quản lý thông tin cá nhân cơ bản.
- Tạo ticket mới.
- Xem danh sách và trạng thái các ticket do mình tạo.
- Bổ sung nội dung hoặc phản hồi cho kỹ thuật viên.
- Xác nhận kết quả xử lý hoặc yêu cầu mở lại ticket theo quy định.

### 4.2. Kỹ thuật viên - TECHNICIAN

Là người tiếp nhận và xử lý yêu cầu CNTT.

- Xem các ticket được phân công hoặc ticket chưa có người nhận.
- Tiếp nhận ticket nếu có quyền.
- Cập nhật trạng thái, mức độ ưu tiên và nội dung xử lý.
- Trao đổi với người gửi qua bình luận.
- Ghi chú nội bộ dành riêng cho bộ phận hỗ trợ.
- Chuyển giao ticket cho kỹ thuật viên khác khi cần.
- Theo dõi công việc cá nhân và các ticket sắp hoặc đã quá hạn.

### 4.3. Quản trị viên - ADMIN

Là người quản trị hệ thống và điều phối hoạt động Helpdesk.

- Có quyền xem và quản lý toàn bộ ticket.
- Phân công hoặc thay đổi kỹ thuật viên phụ trách.
- Quản lý người dùng, phòng ban và vai trò của từng tài khoản.
- Quản lý danh mục sự cố.
- Khóa hoặc mở khóa tài khoản.
- Xem dashboard, báo cáo và lịch sử hệ thống.

### 4.4. Ma trận phân quyền dự kiến

| Chức năng | EMPLOYEE | TECHNICIAN | ADMIN |
|---|:---:|:---:|:---:|
| Đăng nhập, xem hồ sơ cá nhân | Có | Có | Có |
| Tạo ticket | Có | Có | Có |
| Xem ticket do mình tạo | Có | Có | Có |
| Xem ticket được phân công | Không | Có | Có |
| Xem toàn bộ ticket | Không | Theo phạm vi | Có |
| Bình luận công khai | Có | Có | Có |
| Tạo ghi chú nội bộ | Không | Có | Có |
| Nhận hoặc chuyển giao ticket | Không | Có | Có |
| Thay đổi trạng thái ticket | Hạn chế | Có | Có |
| Quản lý người dùng và vai trò | Không | Không | Có |
| Quản lý phòng ban | Không | Không | Có |
| Quản lý danh mục | Không | Không | Có |
| Xem dashboard cá nhân | Có | Có | Có |
| Xem báo cáo toàn hệ thống | Không | Hạn chế | Có |

Quyền thực tế phải được kiểm tra ở backend. Việc ẩn nút trên giao diện chỉ giúp cải thiện trải nghiệm, không được xem là một cơ chế bảo mật.

## 5. Phạm vi đề tài

### 5.1. Phạm vi chức năng cốt lõi

1. **Xác thực và phân quyền**
   - Đăng nhập bằng email hoặc tên đăng nhập và mật khẩu.
   - Phát hành access token và refresh token JWT.
   - Làm mới access token và thu hồi refresh token khi logout.
   - Phân quyền theo vai trò; một tài khoản có thể có một hoặc nhiều vai trò.
   - Khóa tài khoản và từ chối đăng nhập đối với tài khoản không hoạt động.

2. **Quản lý người dùng**
   - Tạo, xem, cập nhật và khóa tài khoản.
   - Gán phòng ban và các vai trò `EMPLOYEE`, `TECHNICIAN`, `ADMIN`.
   - Tìm kiếm, lọc và phân trang danh sách người dùng.

3. **Quản lý ticket**
   - Tạo yêu cầu với tiêu đề, mô tả, danh mục và mức ưu tiên.
   - Sinh mã ticket duy nhất, ví dụ `HD-2026-000001`.
   - Xem danh sách và chi tiết ticket theo quyền.
   - Phân công kỹ thuật viên.
   - Cập nhật trạng thái và mức ưu tiên.
   - Tìm kiếm, lọc, sắp xếp và phân trang.

4. **Trao đổi và lịch sử xử lý**
   - Bình luận giữa người gửi và bộ phận kỹ thuật.
   - Ghi chú nội bộ cho kỹ thuật viên và quản trị viên.
   - Lưu lịch sử thay đổi trạng thái, người phụ trách và các trường quan trọng.

5. **Quản lý dữ liệu danh mục**
   - Phòng ban.
   - Danh mục yêu cầu.
   - Mức độ ưu tiên dùng enum cố định trong MVP.

6. **Dashboard và thống kê**
   - Số lượng ticket theo trạng thái, danh mục và mức ưu tiên.
   - Số ticket mới, đang xử lý, đã hoàn thành và quá hạn.
   - Khối lượng ticket theo kỹ thuật viên.
   - Thời gian phản hồi và thời gian xử lý trung bình.

### 5.2. Phạm vi mở rộng

- Phân quyền chi tiết đến từng permission thay vì chỉ theo role.
- Cấu hình mức ưu tiên thay vì dùng enum cố định.
- Tải lên và tải xuống tệp đính kèm.
- Thông báo trong ứng dụng và gửi email.
- Đánh giá mức độ hài lòng sau khi ticket hoàn tất.
- Thông báo thời gian thực bằng WebSocket hoặc Server-Sent Events.
- Chính sách SLA theo mức ưu tiên hoặc danh mục.
- Tự động phân công kỹ thuật viên theo danh mục và tải công việc.
- Kho bài viết hướng dẫn và câu hỏi thường gặp.
- Đăng nhập một lần bằng Google Workspace, Microsoft Entra ID hoặc LDAP.
- Tích hợp kênh tiếp nhận từ email, Microsoft Teams hoặc Slack.
- Xuất báo cáo Excel/PDF.
- Nhật ký kiểm toán cấp hệ thống.
- Hỗ trợ nhiều chi nhánh hoặc nhiều đơn vị vận hành.

### 5.3. Ngoài phạm vi phiên bản đồ án

- Quản lý tài sản CNTT chuyên sâu như vòng đời thiết bị, khấu hao và kho linh kiện.
- Quản lý dự án phát triển phần mềm.
- Giám sát hạ tầng mạng theo thời gian thực.
- Remote desktop hoặc điều khiển máy người dùng.
- Chatbot AI tự động xử lý hoàn toàn ticket.
- Hệ thống ITSM đầy đủ theo mọi quy trình ITIL như Problem, Change và Release Management.

Các chức năng ngoài phạm vi có thể được phát triển sau nhưng không nên làm phân tán mục tiêu chính của đồ án: quản lý trọn vòng đời ticket.

### 5.4. Yêu cầu phi chức năng

| Nhóm yêu cầu | Mục tiêu đề xuất cho phiên bản đồ án |
|---|---|
| Hiệu năng | API danh sách thông thường phản hồi dưới 2 giây với dữ liệu demo; mọi danh sách lớn đều phân trang phía server. |
| Tính đúng đắn | Chuyển trạng thái, phân công và ghi lịch sử phải thành công hoặc thất bại cùng nhau trong một transaction. |
| Bảo mật | Chỉ login và refresh được truy cập không cần access token; quyền được kiểm tra ở backend và mật khẩu/token dài hạn không lưu dạng rõ. |
| Khả dụng | Lỗi được hiển thị rõ ràng, không làm mất dữ liệu form; giao diện có loading, empty và error state. |
| Tương thích | Giao diện hoạt động trên các phiên bản hiện hành của Chrome, Edge và Firefox; responsive từ mobile đến desktop. |
| Bảo trì | Backend tuân theo mô hình MC + API Resource của Laravel, dùng Form Request, migration và test cho nghiệp vụ quan trọng. |
| Khả năng mở rộng | Tách biệt frontend và backend qua REST API; tổ chức Controller, Model và API Resource rõ ràng để bổ sung chức năng sau MVP. |
| Truy vết | Mọi thay đổi quan trọng của ticket có người thực hiện, thời điểm và giá trị trước/sau. |
| Sao lưu | Môi trường triển khai phải có cơ chế sao lưu PostgreSQL và kiểm tra khả năng phục hồi định kỳ. |
| Quan sát hệ thống | Có log lỗi, correlation ID và health check; không ghi dữ liệu nhạy cảm vào log. |

## 6. Quy trình nghiệp vụ chính

### 6.1. Vòng đời ticket

```mermaid
stateDiagram-v2
    [*] --> NEW: Nhân viên tạo ticket
    NEW --> ASSIGNED: Phân công kỹ thuật viên
    NEW --> CANCELLED: Người gửi hủy
    ASSIGNED --> IN_PROGRESS: Bắt đầu xử lý
    ASSIGNED --> NEW: Hủy phân công
    IN_PROGRESS --> WAITING_RESPONSE: Chờ người gửi phản hồi
    WAITING_RESPONSE --> IN_PROGRESS: Đã nhận phản hồi
    IN_PROGRESS --> RESOLVED: Đề xuất hoàn tất
    RESOLVED --> CLOSED: Người gửi xác nhận hoặc tự động đóng
    RESOLVED --> IN_PROGRESS: Mở lại do chưa đạt yêu cầu
    NEW --> CANCELLED: Admin hủy
    ASSIGNED --> CANCELLED: Admin hủy
    CANCELLED --> [*]
    CLOSED --> [*]
```

### 6.2. Ý nghĩa trạng thái

| Trạng thái | Ý nghĩa |
|---|---|
| `NEW` | Ticket vừa được tạo, chưa có người phụ trách. |
| `ASSIGNED` | Ticket đã được phân công nhưng kỹ thuật viên chưa bắt đầu xử lý. |
| `IN_PROGRESS` | Kỹ thuật viên đang xử lý. |
| `WAITING_RESPONSE` | Đang chờ người gửi cung cấp thêm thông tin hoặc xác nhận. |
| `RESOLVED` | Kỹ thuật viên đã đưa ra giải pháp và chờ xác nhận. |
| `CLOSED` | Ticket đã hoàn tất và kết thúc quy trình. |
| `CANCELLED` | Ticket bị hủy và không tiếp tục xử lý. |

### 6.3. Mức độ ưu tiên gợi ý

| Mức độ | Diễn giải | Ví dụ |
|---|---|---|
| `LOW` | Ảnh hưởng nhỏ, có giải pháp tạm thời. | Cài thêm phần mềm không khẩn cấp. |
| `MEDIUM` | Ảnh hưởng đến công việc của một người hoặc nhóm nhỏ. | Không sử dụng được máy in phòng ban. |
| `HIGH` | Công việc quan trọng bị gián đoạn. | Người dùng không đăng nhập được hệ thống nghiệp vụ. |
| `URGENT` | Sự cố nghiêm trọng, ảnh hưởng diện rộng hoặc hoạt động kinh doanh. | Mất mạng toàn công ty, dịch vụ chính ngừng hoạt động. |

Mức ưu tiên nên được lưu trong bảng cấu hình để quản trị viên có thể thay đổi tên, thứ tự, màu hiển thị và thời hạn SLA mà không cần sửa mã nguồn.

### 6.4. Quy tắc nghiệp vụ quan trọng

- Mỗi ticket phải có đúng một người tạo, một danh mục và một mức ưu tiên.
- Một ticket có thể chưa có kỹ thuật viên khi mới tạo, nhưng chỉ có tối đa một người phụ trách chính tại một thời điểm.
- Mọi lần thay đổi trạng thái hoặc người phụ trách phải tạo bản ghi lịch sử.
- Người dùng thông thường chỉ được xem ticket do mình tạo, trừ khi được cấp quyền khác.
- Kỹ thuật viên chỉ được xem ticket thuộc phạm vi được giao hoặc phạm vi nhóm hỗ trợ theo cấu hình.
- Chỉ kỹ thuật viên hoặc quản trị viên được tạo ghi chú nội bộ.
- Người gửi không được chỉnh sửa nội dung gốc sau khi ticket đã bắt đầu xử lý; thông tin bổ sung được gửi dưới dạng bình luận.
- Chỉ ticket ở trạng thái `RESOLVED` mới được chuyển sang `CLOSED`.
- Ticket `CLOSED` hoặc `CANCELLED` không được cập nhật nghiệp vụ, trừ thao tác mở lại có kiểm soát.
- Mỗi người dùng thuộc một phòng ban và phải có ít nhất một vai trò.
- Không xóa cứng ticket và lịch sử xử lý. Dữ liệu danh mục đang được sử dụng nên chuyển sang trạng thái ngừng hoạt động thay vì xóa.
- Backend phải tự lấy danh tính người thao tác từ thông tin xác thực, không nhận `createdBy` hoặc `updatedBy` tùy ý từ client.

## 7. Kiến trúc hệ thống

### 7.1. Kiến trúc Client-Server tách biệt

```mermaid
flowchart LR
    U[Người dùng] --> SPA[ReactJS SPA]
    SPA -->|HTTPS / JSON REST API| RT[Laravel API Routes]
    RT --> MW[JWT Middleware]
    MW --> FR[Form Request]
    FR --> C[Controller]
    C --> P[Policy / Gate]
    C --> M[Eloquent Model]
    M --> DB[(PostgreSQL)]
    M --> AR[API Resource]
    AR -->|JSON Response| SPA
```

Hệ thống sử dụng **Kiến trúc Client-Server tách biệt (Decoupled/Headless Architecture)**. Backend Laravel đóng vai trò RESTful API theo mô hình **MC + API Resource** để truy cập dữ liệu và tuần tự hóa (serialize) response JSON. Frontend ReactJS là một Single Page Application (SPA) độc lập, tiêu thụ API và tự quản lý toàn bộ UI/UX.

Frontend và backend được phát triển, chạy và triển khai độc lập. Hai phía chỉ phụ thuộc vào hợp đồng REST API, gồm endpoint, HTTP method, request schema, response schema và status code. Backend không sử dụng Blade để dựng giao diện nghiệp vụ; thư mục `resources/views` mặc định của Laravel không nằm trong thiết kế giao diện chính.

### 7.2. Mô hình MC + API Resource trong Laravel

#### Model

- Eloquent Model ánh xạ các bảng PostgreSQL và khai báo relationship.
- Model chứa query scope, cast, accessor/mutator và các quy tắc gắn trực tiếp với dữ liệu của chính Model.
- Model không xử lý HTTP request hoặc tự tạo HTTP response.

#### Controller

- Tiếp nhận request đã đi qua middleware và Form Request.
- Điều phối nghiệp vụ bằng cách gọi Eloquent Model, Policy/Gate và `DB::transaction()`.
- Trả response thông qua API Resource cùng HTTP status code phù hợp.
- Controller được tách theo tài nguyên hoặc nhóm endpoint để tránh một Controller đảm nhận quá nhiều chức năng.

#### API Resource

- Đóng vai trò biểu diễn dữ liệu API thay cho Blade View ở backend.
- Chuyển Eloquent Model hoặc Collection thành cấu trúc JSON ổn định.
- Chỉ công khai các trường cần thiết, ẩn password hash, token hash và dữ liệu nội bộ.
- Giúp response không phụ thuộc trực tiếp vào cấu trúc bảng cơ sở dữ liệu.

ReactJS đảm nhận View thực tế mà người dùng tương tác. Vì vậy, nếu xét toàn hệ thống, mô hình có thể hiểu là ReactJS (View) giao tiếp với Laravel Controller và Eloquent Model thông qua REST API.

### 7.3. Các thành phần hỗ trợ

- **Form Request:** Validation và chuẩn hóa dữ liệu đầu vào.
- **API Resource:** Serialize Eloquent Model thành hợp đồng JSON.
- **JWT Middleware:** Xác thực access token từ header `Authorization`.
- **Policy/Gate:** Phân quyền theo vai trò và theo tài nguyên cụ thể.
- **Exception Handler:** Chuẩn hóa lỗi trả về cho frontend.
- **Query Scope:** Xây dựng bộ lọc ticket và tái sử dụng truy vấn trong Eloquent Model.
- **Eloquent Event/Cast:** Quản lý timestamp, enum và chuyển đổi dữ liệu.
- **Migration/Seeder/Factory:** Quản lý schema và dữ liệu phát triển/kiểm thử.
- **Configuration:** CORS, JWT, database, logging và OpenAPI.

Các thành phần này hỗ trợ MVC/API nhưng không được tổ chức thành Service, Action hoặc Repository Layer riêng.

### 7.4. Luồng xử lý và nguyên tắc tổ chức

```text
React SPA
    -> API Route
    -> JWT Middleware
    -> Form Request
    -> Controller
    -> Policy/Gate
    -> Eloquent Model
    -> PostgreSQL
    -> API Resource
    -> JSON Response
    -> React SPA
```

- Controller trực tiếp điều phối use case và sử dụng Eloquent Model; không tạo thêm Service, Action hoặc Repository.
- Form Request xử lý validation; Policy/Gate xử lý quyền trên tài nguyên để Controller tập trung vào luồng nghiệp vụ.
- Eloquent Model không được trả trực tiếp qua API; response phải đi qua API Resource.
- Mỗi thao tác cập nhật nhiều bảng liên quan phải nằm trong cùng transaction khi cần tính toàn vẹn.
- Thay đổi ticket và ghi `ticket_histories` phải được Controller thực hiện trong cùng `DB::transaction()`.
- Middleware xử lý xác thực và quyền tổng quát; Policy/Gate xử lý quyền trên dữ liệu cụ thể.

## 8. Cấu trúc thư mục dự kiến

Backend và frontend được tách thành hai thư mục độc lập, nằm ngang hàng trong thư mục dự án.

```text
ITHelpdeskManagement/
|-- BackEnd-LV/                        # Laravel REST API
|   |-- app/
|   |   |-- Enums/                     # Trạng thái và hằng số nghiệp vụ
|   |   |-- Exceptions/                # Exception nghiệp vụ
|   |   |-- Http/
|   |   |   |-- Controllers/Api/V1/    # REST controllers
|   |   |   |-- Middleware/            # JWT và kiểm tra truy cập
|   |   |   |-- Requests/              # Form Request validation
|   |   |   `-- Resources/             # Serialize JSON response
|   |   |-- Models/                    # Eloquent models
|   |   `-- Policies/                  # Quyền theo tài nguyên
|   |-- bootstrap/
|   |-- config/
|   |-- database/
|   |   |-- factories/
|   |   |-- migrations/
|   |   `-- seeders/
|   |-- routes/
|   |   `-- api.php
|   |-- tests/
|   |   |-- Feature/
|   |   `-- Unit/
|   |-- artisan
|   |-- composer.json
|   `-- README.md
|-- BackEnd-SB/                        # Backend cũ, chỉ giữ để đối chiếu
`-- FrontEnd-RJ/                      # React JavaScript + Vite
    |-- public/
    |-- src/
    |   |-- assets/
    |   |-- App.jsx
    |   |-- main.jsx
    |   |-- App.css
    |   `-- index.css
    |-- index.html
    |-- package.json
    |-- vite.config.js
    `-- README.md
```

Các thư mục nghiệp vụ như `api`, `components`, `layouts`, `pages`, `routes`, `hooks` và `utils` sẽ được bổ sung vào frontend khi triển khai use case tương ứng.

## 9. Công nghệ sử dụng

### 9.1. Backend

| Công nghệ | Vai trò | Trạng thái |
|---|---|---|
| PHP 8.2 | Ngôn ngữ backend | Đã có |
| Laravel 12.69.1 | Web framework và nền tảng ứng dụng | Đã có |
| Laravel Routing và Controller | Xây dựng REST API | Đã có |
| Eloquent ORM / Query Builder | Ánh xạ và truy cập dữ liệu | Đã có |
| Form Request Validation | Kiểm tra dữ liệu đầu vào | Đã có trong framework |
| Middleware, Policies và Gates | Xác thực và phân quyền | Đã có trong framework |
| API Resources | Chuẩn hóa JSON response | Đã có trong framework |
| PostgreSQL PDO Driver | Kết nối PostgreSQL | Cần cấu hình |
| JWT library | Access token và refresh token cho xác thực SPA | Dự kiến bổ sung |
| Laravel Migration | Quản lý phiên bản schema | Đã có trong framework |
| OpenAPI/Swagger package | Tài liệu và giao diện thử API | Dự kiến bổ sung |

### 9.2. Frontend

| Công nghệ | Vai trò |
|---|---|
| React | Xây dựng giao diện SPA |
| JavaScript | Ngôn ngữ phát triển frontend |
| Vite | Khởi tạo và build frontend |
| React Router | Điều hướng và bảo vệ route |
| Axios | Giao tiếp REST API và interceptor token |
| React Hook Form | Quản lý form |
| Zod hoặc Yup | Kiểm tra dữ liệu phía client |
| Material UI hoặc Ant Design | Bộ component cho dashboard quản trị |
| TanStack Query | Quản lý server state, cache và loading state |
| Recharts | Biểu đồ dashboard |

Chỉ nên chọn một UI library và một validation library để giao diện nhất quán và tránh tăng kích thước bundle không cần thiết.

### 9.3. Cơ sở dữ liệu và hạ tầng

| Công nghệ | Vai trò |
|---|---|
| PostgreSQL | Cơ sở dữ liệu quan hệ chính |
| Docker / Docker Compose | Chuẩn hóa môi trường phát triển và triển khai |
| Composer | Quản lý dependency và autoload backend |
| Git | Quản lý phiên bản mã nguồn |
| Postman/Bruno | Kiểm thử API thủ công |

### 9.4. Kiểm thử

| Công nghệ | Vai trò |
|---|---|
| PHPUnit 11 | Unit test và feature test backend |
| Mockery | Giả lập dependency trong unit test |
| Laravel HTTP Tests | Kiểm thử controller/API và middleware |
| Model Factory / RefreshDatabase | Tạo dữ liệu và cô lập database test |
| Vitest | Unit test frontend |
| React Testing Library | Kiểm thử component theo hành vi người dùng |

## 10. Thiết kế cơ sở dữ liệu

### 10.1. Quyết định thiết kế cho MVP

Mô hình dữ liệu nghiệp vụ của MVP sử dụng **9 bảng cốt lõi**:

1. `departments`
2. `users`
3. `roles`
4. `user_roles`
5. `categories`
6. `tickets`
7. `ticket_comments`
8. `ticket_histories`
9. `refresh_tokens`

Các migration mặc định được tạo cùng Laravel hiện chỉ phục vụ việc kiểm tra bộ khung bằng SQLite. Trước khi kết nối PostgreSQL, nhóm sẽ điều chỉnh hoặc thay thế chúng theo schema bên dưới. Các bảng hạ tầng như `sessions`, `cache`, `jobs` chỉ được giữ nếu chọn database làm driver tương ứng và không được tính vào 9 bảng nghiệp vụ của ERD.

Các dữ liệu có tập giá trị nhỏ và ít thay đổi được lưu bằng enum trong mã nguồn:

- `TicketPriority`: `LOW`, `MEDIUM`, `HIGH`, `URGENT`.
- `TicketStatus`: `NEW`, `ASSIGNED`, `IN_PROGRESS`, `WAITING_RESPONSE`, `RESOLVED`, `CLOSED`, `CANCELLED`.

Ba vai trò hệ thống `EMPLOYEE`, `TECHNICIAN`, `ADMIN` được lưu trong bảng `roles`. Quyền của từng role được định nghĩa bằng middleware và Laravel Policy/Gate; chưa cần bảng permission riêng. README và mã nguồn sử dụng thống nhất ba giá trị này, không thêm tiền tố `ROLE_`.

Các nguyên tắc chung:

- PostgreSQL là hệ quản trị cơ sở dữ liệu chính.
- Khóa chính dùng `BIGINT` tự tăng.
- Bảng nghiệp vụ có `created_at` và `updated_at`.
- Mã phòng ban, email, username, tên role, mã danh mục, mã ticket và token hash có unique constraint phù hợp.
- Không xóa cứng user, category, ticket và lịch sử; dùng trạng thái hoạt động hoặc trạng thái nghiệp vụ.
- Schema được tạo và cập nhật bằng Laravel Migration.

### 10.2. Sơ đồ ERD MVP

```mermaid
erDiagram
    DEPARTMENTS ||--o{ USERS : contains
    USERS ||--o{ USER_ROLES : has
    ROLES ||--o{ USER_ROLES : grants
    USERS ||--o{ TICKETS : creates
    USERS o|--o{ TICKETS : handles
    CATEGORIES ||--o{ TICKETS : classifies
    TICKETS ||--o{ TICKET_COMMENTS : contains
    USERS ||--o{ TICKET_COMMENTS : writes
    TICKETS ||--o{ TICKET_HISTORIES : records
    USERS o|--o{ TICKET_HISTORIES : performs
    USERS ||--o{ REFRESH_TOKENS : owns

    DEPARTMENTS {
        bigint id PK
        varchar code UK
        varchar name
        text description
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
    USERS {
        bigint id PK
        bigint department_id FK
        varchar username UK
        varchar email UK
        varchar password_hash
        varchar full_name
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
    ROLES {
        bigint id PK
        varchar name UK
        varchar description
    }
    USER_ROLES {
        bigint user_id PK,FK
        bigint role_id PK,FK
        timestamp assigned_at
    }
    CATEGORIES {
        bigint id PK
        varchar code UK
        varchar name
        text description
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
    TICKETS {
        bigint id PK
        varchar ticket_code UK
        bigint requester_id FK
        bigint assignee_id FK
        bigint category_id FK
        varchar title
        text description
        varchar status
        varchar priority
        timestamp first_responded_at
        timestamp resolved_at
        timestamp closed_at
        timestamp due_at
        timestamp created_at
        timestamp updated_at
    }
    TICKET_COMMENTS {
        bigint id PK
        bigint ticket_id FK
        bigint author_id FK
        text content
        boolean is_internal
        timestamp created_at
        timestamp updated_at
    }
    TICKET_HISTORIES {
        bigint id PK
        bigint ticket_id FK
        bigint actor_id FK
        varchar action
        varchar field_name
        text old_value
        text new_value
        varchar description
        timestamp created_at
    }
    REFRESH_TOKENS {
        bigint id PK
        bigint user_id FK
        varchar token_hash UK
        timestamp expires_at
        timestamp revoked_at
        varchar device_info
        timestamp created_at
    }
```

### 10.3. Giải thích các bảng

#### 10.3.1. `departments` - Phòng ban

Lưu các đơn vị tổ chức trong công ty như IT, Nhân sự, Kế toán và Kinh doanh.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính. |
| `code` | `VARCHAR(30)` | Mã phòng ban, duy nhất. |
| `name` | `VARCHAR(150)` | Tên phòng ban. |
| `description` | `TEXT` | Mô tả, có thể null. |
| `is_active` | `BOOLEAN` | Phòng ban còn hoạt động hay không. |
| `created_at` | `TIMESTAMPTZ` | Thời điểm tạo. |
| `updated_at` | `TIMESTAMPTZ` | Thời điểm cập nhật. |

Không xóa cứng phòng ban đã có người dùng; chuyển `is_active` thành `false`.

#### 10.3.2. `users` - Người dùng

Lưu chung tài khoản nhân viên, kỹ thuật viên và quản trị viên. Vai trò được liên kết qua `user_roles`.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính. |
| `department_id` | `BIGINT` | FK đến `departments`, bắt buộc. |
| `username` | `VARCHAR(50)` | Tên đăng nhập, duy nhất. |
| `email` | `VARCHAR(150)` | Email công ty, duy nhất. |
| `password_hash` | `VARCHAR(255)` | Mật khẩu đã băm. |
| `full_name` | `VARCHAR(150)` | Họ tên hiển thị. |
| `phone` | `VARCHAR(20)` | Số điện thoại, có thể null. |
| `is_active` | `BOOLEAN` | Tài khoản có được đăng nhập hay không. |
| `last_login_at` | `TIMESTAMPTZ` | Lần đăng nhập gần nhất. |
| `created_at` | `TIMESTAMPTZ` | Thời điểm tạo. |
| `updated_at` | `TIMESTAMPTZ` | Thời điểm cập nhật. |

#### 10.3.3. `roles` - Vai trò

Lưu các vai trò hệ thống dùng bởi middleware và Laravel Policy/Gate.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính. |
| `name` | `VARCHAR(50)` | `EMPLOYEE`, `TECHNICIAN`, `ADMIN`; duy nhất. |
| `description` | `VARCHAR(255)` | Mô tả vai trò. |

Các role được tạo bằng migration và không cho đổi `name` tùy ý vì mã nguồn bảo mật phụ thuộc vào các giá trị này.

#### 10.3.4. `user_roles` - Vai trò người dùng

Bảng trung gian biểu diễn quan hệ nhiều-nhiều giữa `users` và `roles`.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `user_id` | `BIGINT` | PK thành phần, FK đến `users`. |
| `role_id` | `BIGINT` | PK thành phần, FK đến `roles`. |
| `assigned_at` | `TIMESTAMPTZ` | Thời điểm gán vai trò. |

Khóa chính kết hợp `(user_id, role_id)` ngăn một vai trò bị gán trùng cho cùng tài khoản. Ứng dụng phải từ chối danh sách role rỗng để bảo đảm mỗi user có ít nhất một role.

#### 10.3.5. `categories` - Danh mục yêu cầu

Lưu nhóm sự cố như Phần cứng, Phần mềm, Mạng, Tài khoản, Email và Máy in.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính. |
| `code` | `VARCHAR(30)` | Mã danh mục, duy nhất. |
| `name` | `VARCHAR(120)` | Tên danh mục. |
| `description` | `TEXT` | Mô tả, có thể null. |
| `is_active` | `BOOLEAN` | Cho phép chọn khi tạo ticket. |
| `created_at` | `TIMESTAMPTZ` | Thời điểm tạo. |
| `updated_at` | `TIMESTAMPTZ` | Thời điểm cập nhật. |

MVP chỉ hỗ trợ danh mục một cấp. Quan hệ danh mục cha-con được để dành cho giai đoạn mở rộng.

#### 10.3.6. `tickets` - Yêu cầu hỗ trợ

Đây là bảng trung tâm, lưu toàn bộ thông tin và trạng thái hiện tại của yêu cầu.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính nội bộ. |
| `ticket_code` | `VARCHAR(30)` | Mã công khai, duy nhất. |
| `requester_id` | `BIGINT` | FK đến người tạo trong `users`, bắt buộc. |
| `assignee_id` | `BIGINT` | FK đến kỹ thuật viên trong `users`, có thể null. |
| `category_id` | `BIGINT` | FK đến `categories`, bắt buộc. |
| `title` | `VARCHAR(200)` | Tiêu đề ngắn gọn. |
| `description` | `TEXT` | Mô tả chi tiết. |
| `status` | `VARCHAR(30)` | Giá trị thuộc `TicketStatus`, được kiểm tra bằng enum và validation trong Laravel. |
| `priority` | `VARCHAR(30)` | Giá trị thuộc `TicketPriority`, được kiểm tra bằng enum và validation trong Laravel. |
| `first_responded_at` | `TIMESTAMPTZ` | Phản hồi đầu tiên của kỹ thuật viên. |
| `resolved_at` | `TIMESTAMPTZ` | Thời điểm giải quyết. |
| `closed_at` | `TIMESTAMPTZ` | Thời điểm đóng. |
| `due_at` | `TIMESTAMPTZ` | Hạn xử lý nếu áp dụng quy tắc đơn giản. |
| `created_at` | `TIMESTAMPTZ` | Thời điểm tạo. |
| `updated_at` | `TIMESTAMPTZ` | Thời điểm cập nhật. |

#### 10.3.7. `ticket_comments` - Trao đổi

Lưu phản hồi giữa người gửi và kỹ thuật viên, đồng thời hỗ trợ ghi chú nội bộ.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính. |
| `ticket_id` | `BIGINT` | FK đến `tickets`, bắt buộc. |
| `author_id` | `BIGINT` | FK đến `users`, bắt buộc. |
| `content` | `TEXT` | Nội dung trao đổi. |
| `is_internal` | `BOOLEAN` | `true` nếu chỉ technician/admin được xem. |
| `created_at` | `TIMESTAMPTZ` | Thời điểm tạo. |
| `updated_at` | `TIMESTAMPTZ` | Thời điểm cập nhật. |

Backend phải loại bỏ ghi chú nội bộ khỏi response dành cho employee.

#### 10.3.8. `ticket_histories` - Lịch sử xử lý

Lưu dấu vết những thay đổi quan trọng của ticket.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính. |
| `ticket_id` | `BIGINT` | FK đến `tickets`, bắt buộc. |
| `actor_id` | `BIGINT` | FK đến `users`; có thể null với tác vụ hệ thống. |
| `action` | `VARCHAR(50)` | `CREATED`, `STATUS_CHANGED`, `ASSIGNED`... |
| `field_name` | `VARCHAR(100)` | Trường thay đổi, có thể null. |
| `old_value` | `TEXT` | Giá trị cũ. |
| `new_value` | `TEXT` | Giá trị mới. |
| `description` | `VARCHAR(500)` | Nội dung thân thiện để hiển thị timeline. |
| `created_at` | `TIMESTAMPTZ` | Thời điểm phát sinh. |

Đây là dữ liệu chỉ thêm mới. API thông thường không được sửa hoặc xóa lịch sử.

#### 10.3.9. `refresh_tokens` - Phiên đăng nhập

Lưu phiên JWT dài hạn để cấp access token mới và hỗ trợ thu hồi phiên khi logout.

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính. |
| `user_id` | `BIGINT` | FK đến `users`, bắt buộc. |
| `token_hash` | `VARCHAR(255)` | Hash của refresh token, duy nhất. |
| `expires_at` | `TIMESTAMPTZ` | Thời điểm hết hạn. |
| `revoked_at` | `TIMESTAMPTZ` | Thời điểm thu hồi; null nếu còn hiệu lực. |
| `device_info` | `VARCHAR(500)` | Thông tin thiết bị, có thể null. |
| `created_at` | `TIMESTAMPTZ` | Thời điểm phát hành. |

Không lưu refresh token dạng rõ trong database. Token chỉ hợp lệ khi chưa hết hạn, chưa bị thu hồi và thuộc tài khoản đang hoạt động.

### 10.4. Các mối quan hệ

| Quan hệ | Kiểu | Giải thích |
|---|---|---|
| `departments` - `users` | 1 - N | Một phòng ban có nhiều người dùng; mỗi người dùng thuộc một phòng ban. |
| `users` - `roles` | N - N | Một người có nhiều vai trò và một vai trò có thể gán cho nhiều người thông qua `user_roles`. |
| `users(requester)` - `tickets` | 1 - N | Một người có thể tạo nhiều ticket; mỗi ticket có đúng một người tạo. |
| `users(assignee)` - `tickets` | 1 - N | Một kỹ thuật viên xử lý nhiều ticket; ticket có thể chưa có người xử lý. |
| `categories` - `tickets` | 1 - N | Một danh mục có nhiều ticket; mỗi ticket thuộc một danh mục. |
| `tickets` - `ticket_comments` | 1 - N | Một ticket có nhiều trao đổi. |
| `users` - `ticket_comments` | 1 - N | Một người dùng có thể viết nhiều trao đổi. |
| `tickets` - `ticket_histories` | 1 - N | Một ticket có nhiều mốc lịch sử. |
| `users` - `ticket_histories` | 0..1 - N | Lịch sử có thể do người dùng hoặc tác vụ hệ thống tạo. |
| `users` - `refresh_tokens` | 1 - N | Một người có thể có nhiều phiên đăng nhập trên các thiết bị khác nhau. |

### 10.5. Bảng để dành cho giai đoạn mở rộng

Các bảng dưới đây **không thuộc MVP** và chỉ được thêm khi chức năng tương ứng thực sự được triển khai:

| Bảng tương lai | Khi nào cần bổ sung |
|---|---|
| `permissions`, `role_permissions` | Khi cần cấu hình quyền chi tiết động thay vì định nghĩa quyền role trong mã nguồn. |
| `priorities` | Khi mức ưu tiên và SLA phải cấu hình từ giao diện. |
| `ticket_attachments` | Khi triển khai upload/download tệp. |
| `notifications` | Khi có trung tâm thông báo trong ứng dụng. |
| `satisfaction_ratings` | Khi triển khai đánh giá chất lượng hỗ trợ. |

Nguyên tắc mở rộng là chỉ tạo bảng khi có use case, API, giao diện và kiểm thử tương ứng. Điều này giúp schema luôn phản ánh chức năng thực tế thay vì chuẩn bị quá nhiều cấu trúc chưa dùng.

## 11. Thiết kế REST API dự kiến

### 11.1. Quy ước chung

- Base URL: `/api/v1`.
- Dữ liệu trao đổi: `application/json`.
- Tên tài nguyên dùng danh từ số nhiều, ví dụ `/tickets`.
- Sử dụng đúng HTTP method và status code.
- Thời gian trả về theo chuẩn ISO 8601.
- API danh sách hỗ trợ `page`, `size`, `sort` và các tham số lọc.
- Không trả Eloquent Model trực tiếp; dùng API Resource để kiểm soát response.
- Không trả password hash, token hash hoặc thông tin nội bộ cho client.

### 11.2. Nhóm endpoint

#### Authentication

| Method | Endpoint | Mô tả |
|---|---|---|
| `POST` | `/api/v1/auth/login` | Đăng nhập. |
| `POST` | `/api/v1/auth/refresh` | Dùng refresh token để cấp access token mới. |
| `POST` | `/api/v1/auth/logout` | Thu hồi refresh token hiện tại. |
| `POST` | `/api/v1/auth/logout-all` | Thu hồi toàn bộ phiên của người dùng. |
| `GET` | `/api/v1/auth/me` | Lấy thông tin người dùng hiện tại. |
| `PUT` | `/api/v1/auth/change-password` | Đổi mật khẩu. |

#### Tickets

| Method | Endpoint | Mô tả |
|---|---|---|
| `POST` | `/api/v1/tickets` | Tạo ticket. |
| `GET` | `/api/v1/tickets` | Danh sách ticket theo quyền và bộ lọc. |
| `GET` | `/api/v1/tickets/{id}` | Chi tiết ticket. |
| `PATCH` | `/api/v1/tickets/{id}` | Cập nhật các trường được phép. |
| `PATCH` | `/api/v1/tickets/{id}/status` | Chuyển trạng thái. |
| `PATCH` | `/api/v1/tickets/{id}/assignee` | Phân công hoặc chuyển giao. |
| `POST` | `/api/v1/tickets/{id}/comments` | Thêm bình luận/ghi chú. |
| `GET` | `/api/v1/tickets/{id}/comments` | Danh sách trao đổi theo quyền. |
| `GET` | `/api/v1/tickets/{id}/history` | Timeline lịch sử xử lý. |

Chiến lược tải trang chi tiết ticket:

- `GET /api/v1/tickets/{id}` chỉ trả thông tin cốt lõi của ticket cùng thông tin tóm tắt về requester, assignee và category; không nhúng toàn bộ comments hoặc history.
- `GET /api/v1/tickets/{id}/comments` trả danh sách comments có phân trang. Backend tự loại ghi chú nội bộ khi người gọi là `EMPLOYEE`.
- `GET /api/v1/tickets/{id}/history` trả timeline có phân trang và được gọi khi người dùng mở khu vực lịch sử.
- Khi mở trang chi tiết, frontend gọi API chi tiết ticket và trang comments đầu tiên song song. History được tải riêng khi cần. Cách này giữ response chi tiết gọn, hỗ trợ phân trang và tránh tải toàn bộ dữ liệu trao đổi/lịch sử của ticket lâu năm.

Bộ lọc ticket đề xuất:

```text
GET /api/v1/tickets?keyword=printer&status=IN_PROGRESS&priority=HIGH
    &categoryId=3&assigneeId=12&createdFrom=2026-08-01
    &createdTo=2026-08-31&page=0&size=20&sort=createdAt,desc
```

#### Quản trị người dùng và danh mục

| Method | Endpoint | Mô tả |
|---|---|---|
| `GET/POST` | `/api/v1/users` | Danh sách / tạo người dùng. |
| `GET/PATCH` | `/api/v1/users/{id}` | Xem / cập nhật người dùng. |
| `PATCH` | `/api/v1/users/{id}/status` | Khóa hoặc mở khóa. |
| `PUT` | `/api/v1/users/{id}/roles` | Thay thế danh sách vai trò của người dùng. |
| `GET` | `/api/v1/roles` | Lấy danh sách vai trò hệ thống. |
| `GET/POST` | `/api/v1/departments` | Danh sách / tạo phòng ban. |
| `GET/PATCH` | `/api/v1/departments/{id}` | Xem / cập nhật phòng ban. |
| `GET/POST` | `/api/v1/categories` | Quản lý danh mục. |

#### Dashboard

| Method | Endpoint | Mô tả |
|---|---|---|
| `GET` | `/api/v1/dashboard/summary` | Thống kê tổng quan theo quyền. |
| `GET` | `/api/v1/dashboard/tickets-by-status` | Thống kê theo trạng thái. |
| `GET` | `/api/v1/dashboard/tickets-by-category` | Thống kê theo danh mục. |
| `GET` | `/api/v1/dashboard/technician-performance` | Hiệu suất kỹ thuật viên. |

### 11.3. Response thành công mẫu

```json
{
  "data": {
    "id": 101,
    "ticketCode": "HD-2026-000101",
    "title": "Không kết nối được máy in",
    "status": "IN_PROGRESS",
    "priority": "MEDIUM"
  },
  "timestamp": "2026-08-20T03:15:30Z"
}
```

### 11.4. Response phân trang mẫu

```json
{
  "data": [
    {
      "id": 101,
      "ticketCode": "HD-2026-000101",
      "title": "Không kết nối được máy in",
      "status": "IN_PROGRESS"
    }
  ],
  "page": {
    "number": 0,
    "size": 20,
    "totalElements": 1,
    "totalPages": 1
  },
  "timestamp": "2026-08-20T03:15:30Z"
}
```

### 11.5. Response lỗi mẫu

```json
{
  "status": 400,
  "code": "VALIDATION_ERROR",
  "message": "Dữ liệu không hợp lệ",
  "errors": [
    {
      "field": "title",
      "message": "Tiêu đề không được để trống"
    }
  ],
  "path": "/api/v1/tickets",
  "timestamp": "2026-08-20T03:15:30Z"
}
```

Các mã lỗi nghiệp vụ nên ổn định, ví dụ `TICKET_NOT_FOUND`, `INVALID_STATUS_TRANSITION`, `ACCOUNT_DISABLED`, `ACCESS_DENIED`, để frontend không phải phụ thuộc vào nội dung câu thông báo.

## 12. Thiết kế frontend

### 12.1. Màn hình chính

- Đăng nhập.
- Quên/đổi mật khẩu nếu triển khai.
- Dashboard theo vai trò.
- Danh sách ticket với tìm kiếm, bộ lọc, sắp xếp và phân trang.
- Form tạo ticket.
- Trang chi tiết ticket gồm thông tin, trao đổi và timeline.
- Danh sách công việc của kỹ thuật viên.
- Quản lý người dùng, phòng ban và gán vai trò.
- Quản lý danh mục yêu cầu.
- Trang báo cáo.
- Hồ sơ cá nhân.

### 12.2. Nguyên tắc giao diện

- Giao diện phù hợp ứng dụng vận hành nội bộ: rõ ràng, dễ quét dữ liệu và thao tác nhanh.
- Trạng thái và mức ưu tiên phải có nhãn/màu nhất quán nhưng không chỉ dựa vào màu sắc.
- Các thao tác nguy hiểm như hủy ticket, khóa tài khoản phải có xác nhận.
- Hiển thị đầy đủ loading, empty, error và permission-denied state.
- Form hiển thị lỗi ngay tại trường nhập và giữ dữ liệu khi request thất bại.
- Danh sách dài phải phân trang phía server.
- Route frontend được bảo vệ theo trạng thái đăng nhập và vai trò.
- Giao diện cần responsive cho desktop, tablet và điện thoại; ưu tiên desktop vì đây là công cụ làm việc.

### 12.3. Luồng giao diện ticket

```mermaid
flowchart TD
    A[Danh sách ticket] --> B[Tạo ticket]
    B --> C[Chi tiết ticket]
    A --> C
    C --> D[Bình luận]
    C --> E[Cập nhật trạng thái]
    C --> F[Phân công kỹ thuật viên]
    C --> G[Xem lịch sử]
```

## 13. Bảo mật

### 13.1. Xác thực

Phương án phù hợp với React SPA là JWT:

- Access token có thời gian sống ngắn, ví dụ 15 phút.
- Refresh token có thời gian sống dài hơn, ví dụ 7 ngày.
- Access token gửi trong header `Authorization: Bearer <token>`.
- Khi access token hết hạn, frontend dùng refresh token để yêu cầu token mới.
- Refresh token được xoay vòng sau mỗi lần sử dụng; token cũ bị thu hồi.
- Logout thu hồi refresh token trong database và xóa token ở frontend.
- Đổi mật khẩu hoặc khóa tài khoản phải thu hồi toàn bộ refresh token của tài khoản.
- Không ghi token vào log.

Database chỉ lưu hash của refresh token. Giá trị token rõ chỉ được gửi cho client lúc phát hành và không xuất hiện trong log.

### 13.2. Phân quyền

- Middleware kiểm tra JWT và quyền tổng quát theo role trước khi request vào Controller.
- Laravel Policy/Gate kiểm tra quyền trên từng tài nguyên, ví dụ employee chỉ xem ticket của chính mình.
- Controller kiểm tra các điều kiện nghiệp vụ phụ thuộc trạng thái ticket và dữ liệu thực tế trước khi cập nhật Model.
- Không tin cậy role, user ID hoặc trạng thái do frontend gửi lên.

### 13.3. Bảo vệ dữ liệu

- Băm mật khẩu bằng `Hash` facade của Laravel, ưu tiên Bcrypt hoặc Argon2 theo cấu hình.
- Không đưa secret, mật khẩu database hoặc JWT key vào Git.
- Validation cả cấu trúc lẫn nghiệp vụ ở backend.
- Cấu hình CORS chỉ cho phép origin frontend cần thiết.
- Dùng HTTPS khi triển khai.
- Dùng Eloquent hoặc Query Builder với parameter binding thay vì ghép chuỗi SQL.
- Giới hạn số lần đăng nhập sai nếu triển khai thực tế.
- Tránh lộ stack trace và thông tin nội bộ trong response production.

## 14. Cấu hình môi trường dự kiến

Các giá trị nhạy cảm được truyền bằng biến môi trường. File `.env.example` chỉ chứa giá trị mẫu.

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=helpdesk_db
DB_USERNAME=helpdesk
DB_PASSWORD=change_me

JWT_SECRET=replace_with_a_long_random_secret
JWT_ACCESS_TTL=15
JWT_REFRESH_TTL=10080
```

`JWT_ACCESS_TTL` và `JWT_REFRESH_TTL` được tính bằng phút. Tên biến có thể được điều chỉnh theo thư viện JWT được chọn nhưng hợp đồng access/refresh token phải được giữ nguyên.

Môi trường Laravel gợi ý:

- `local`: phát triển trên máy cá nhân, bật debug có kiểm soát.
- `testing`: dùng SQLite tạm thời hoặc PostgreSQL test độc lập.
- `production`: đặt `APP_DEBUG=false`, không hiển thị stack trace và nhận toàn bộ secret từ biến môi trường.

## 15. Hướng dẫn chạy dự án

Backend Laravel hiện có thể chạy bằng cấu hình SQLite mặc định. Để chạy toàn bộ hệ thống theo thiết kế, cần cấu hình PostgreSQL và triển khai các module nghiệp vụ ở các giai đoạn tiếp theo.

### 15.1. Yêu cầu

- PHP 8.2 trở lên.
- Composer 2.
- PHP extension `pdo_pgsql` khi chuyển sang PostgreSQL.
- PostgreSQL.
- Node.js phiên bản LTS và npm.
- Docker Desktop là tùy chọn nếu dùng Docker Compose.

### 15.2. Backend

Từ thư mục gốc `ITHelpdeskManagement`:

```powershell
cd BackEnd-LV
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan serve
```

Nếu file `.env` đã tồn tại và đã có `APP_KEY`, không cần sao chép hoặc tạo key lại. Sau khi chuyển cấu hình sang PostgreSQL, chạy migration bằng:

```powershell
php artisan migrate
```

Chạy kiểm thử:

```powershell
php artisan test
```

Kiểm tra định dạng mã nguồn:

```powershell
.\vendor\bin\pint --test
```

### 15.3. Frontend

Từ thư mục gốc `ITHelpdeskManagement`:

```powershell
cd FrontEnd-RJ
npm install
npm run dev
```

Địa chỉ local dự kiến:

- Frontend: `http://localhost:5173`.
- Backend API: `http://localhost:8000/api/v1`.
- OpenAPI/Swagger UI: được bổ sung ở giai đoạn nền tảng.

## 16. Dữ liệu khởi tạo

Migration ban đầu nên tạo:

- Ba vai trò: `EMPLOYEE`, `TECHNICIAN`, `ADMIN`.
- Một số phòng ban mẫu: IT, Nhân sự, Kế toán, Kinh doanh.
- Một số danh mục cơ bản: Phần cứng, Phần mềm, Mạng, Tài khoản, Email, Máy in.
- Một tài khoản admin ban đầu thuộc phòng IT và được gán `ADMIN`; mật khẩu lấy từ biến môi trường hoặc script seed riêng.

Bốn mức ưu tiên được khai báo bằng enum trong mã nguồn, không tạo bản ghi database ở MVP.

Không commit mật khẩu admin thật vào migration hoặc README.

## 17. Chiến lược kiểm thử

### 17.1. Unit test

Tập trung vào phương thức Model, Policy và các quy tắc nghiệp vụ được Controller điều phối:

- Tạo ticket hợp lệ và sinh mã ticket.
- Refresh token hết hạn hoặc đã thu hồi không thể dùng lại.
- Refresh token được xoay vòng và token cũ bị vô hiệu hóa.
- Không cho xóa vai trò cuối cùng của một tài khoản.
- Không cho chuyển trạng thái sai quy trình.
- Employee không xem được ticket của người khác.
- Technician chỉ thao tác trong phạm vi được phép.
- Phân công ticket tạo lịch sử chính xác.
- Đóng ticket cập nhật đúng mốc thời gian.

### 17.2. Persistence test

- Kiểm tra truy vấn lọc ticket theo nhiều điều kiện.
- Kiểm tra phân trang và sắp xếp.
- Kiểm tra unique constraint và foreign key.
- Có thể dùng SQLite cho test nhanh; các truy vấn phụ thuộc PostgreSQL phải được kiểm tra lại trên PostgreSQL test độc lập.

### 17.3. Controller/API test

- Request hợp lệ trả đúng status code và schema.
- Validation lỗi trả đúng cấu trúc.
- Request không có token trả `401 Unauthorized`.
- Có token nhưng thiếu quyền trả `403 Forbidden`.
- Tài nguyên không tồn tại trả `404 Not Found`.
- Xung đột dữ liệu trả `409 Conflict` khi phù hợp.

### 17.4. Frontend test

- Route guard theo trạng thái đăng nhập.
- Form tạo ticket và validation.
- Bộ lọc danh sách ticket.
- Hiển thị trạng thái loading, lỗi và rỗng.
- Thao tác cập nhật trạng thái và phân công.

### 17.5. Kịch bản kiểm thử end-to-end quan trọng

1. Employee đăng nhập và tạo ticket.
2. Admin phân công ticket cho technician.
3. Technician bắt đầu xử lý và yêu cầu thêm thông tin.
4. Employee phản hồi.
5. Technician hoàn tất giải pháp.
6. Employee xác nhận đóng ticket.
7. Dashboard phản ánh đúng số liệu và thời gian xử lý.

## 18. Logging và giám sát

- Log request quan trọng bằng request/correlation ID.
- Log các sự kiện đăng nhập thất bại, thay đổi quyền và lỗi hệ thống.
- Không log password, token hoặc secret.
- Phân biệt mức `DEBUG`, `INFO`, `WARN`, `ERROR`.
- Có health endpoint tùy chỉnh hoặc package health check ở giai đoạn triển khai.
- Theo dõi số lỗi API, thời gian phản hồi và trạng thái kết nối database.

## 19. Quy ước phát triển

### 19.1. Backend

- Class dùng PascalCase, method/property dùng camelCase và tuân theo PSR-12.
- Tên bảng và cột PostgreSQL dùng snake_case.
- Form Request và API Resource đặt tên theo mục đích: `CreateTicketRequest`, `UpdateTicketStatusRequest`, `TicketResource`.
- Controller được tách theo tài nguyên; method biểu đạt đúng endpoint và không ôm chức năng của tài nguyên khác.
- Dùng route model binding và dependency injection của Laravel khi phù hợp.
- Không đưa toàn bộ `$request->all()` vào `create()` hoặc `update()`; chỉ dùng dữ liệu đã validate và cấu hình `$fillable`/`$guarded` an toàn.
- Dùng eager loading có chủ đích theo use case để tránh N+1 query.
- Logic gắn trực tiếp với một Model được đặt trong method hoặc query scope của Model; luồng phối hợp nhiều Model do Controller điều phối trong transaction.
- Không đặt nghiệp vụ quan trọng trong Eloquent observer nếu làm luồng xử lý khó theo dõi.
- Mọi migration đã chia sẻ không được sửa nội dung; tạo migration mới để thay đổi.

### 19.2. Frontend

- Component nhỏ, có trách nhiệm rõ ràng.
- Tách server state khỏi UI state.
- Tập trung cấu hình Axios và xử lý lỗi tại một nơi.
- Không gọi API trực tiếp rải rác trong component nếu có thể gom theo module.
- Cấu trúc dữ liệu JavaScript phía frontend phải bám sát hợp đồng JSON do API Resource của backend cung cấp.
- Không lưu dữ liệu nhạy cảm lâu hơn cần thiết trên trình duyệt.

### 19.3. Git

Nhánh gợi ý:

- `main`: phiên bản ổn định.
- `develop`: nhánh tích hợp nếu nhóm có nhiều thành viên.
- `feature/<ten-chuc-nang>`: phát triển chức năng.
- `fix/<ten-loi>`: sửa lỗi.

Commit nên nhỏ, có mục đích rõ ràng. Ví dụ:

```text
feat(ticket): add ticket creation API
fix(security): prevent employees from reading other tickets
test(ticket): cover invalid status transitions
docs(readme): document database relationships
```

## 20. Lộ trình phát triển

### Giai đoạn 0 - Chốt yêu cầu và thiết kế

- Chốt vai trò và ma trận quyền.
- Chốt vòng đời ticket và quy tắc chuyển trạng thái.
- Chốt mô hình dữ liệu cốt lõi.
- Vẽ wireframe các màn hình chính.
- Thống nhất quy ước API và response lỗi.

**Kết quả:** tài liệu yêu cầu đủ rõ để bắt đầu code mà không phải thay đổi kiến trúc liên tục.

### Giai đoạn 1 - Nền tảng backend

- Cấu hình kết nối PostgreSQL và các biến môi trường Laravel.
- Tạo Eloquent Model, relationship và migration cho `departments`, `users`, `roles`, `user_roles` và `categories`.
- Tạo enum/cast cho trạng thái và mức ưu tiên.
- Thiết lập cấu trúc Controller, Form Request, API Resource và Policy theo mô hình MC + API Resource.
- Thiết lập exception rendering và cấu trúc response lỗi thống nhất.
- Thiết lập OpenAPI.

**Kết quả:** ứng dụng kết nối PostgreSQL, migration chạy thành công và API có cấu trúc lỗi thống nhất.

### Giai đoạn 2 - Xác thực JWT và phân quyền

- Login, refresh token, logout và đổi mật khẩu.
- Lưu hash, xoay vòng và thu hồi refresh token.
- Cài thư viện JWT tương thích Laravel 12 và cấu hình key/TTL.
- Tạo JWT authentication middleware.
- Dùng Laravel `Hash` để băm và kiểm tra mật khẩu.
- Role-based access control với một hoặc nhiều vai trò trên mỗi tài khoản.
- Dùng middleware cho quyền tổng quát và Policy/Gate cho quyền trên tài nguyên.
- API quản lý hồ sơ và người dùng cơ bản.
- Test các trường hợp `401`, `403` và quyền theo tài nguyên.

**Kết quả:** mỗi loại người dùng đăng nhập và chỉ truy cập đúng phạm vi.

### Giai đoạn 3 - Nghiệp vụ ticket cốt lõi

- Category và các enum status/priority.
- Tạo, xem, cập nhật ticket.
- Sinh mã ticket.
- Phân công kỹ thuật viên.
- Chuyển trạng thái có kiểm soát.
- Bình luận và lịch sử.
- Tìm kiếm, lọc, phân trang.

**Kết quả:** hoàn thành luồng từ tạo đến đóng ticket qua API.

### Giai đoạn 4 - Frontend React

- Khởi tạo React JavaScript + Vite. **Đã hoàn thành bộ khung ban đầu.**
- Xây dựng layout, route và authentication state.
- Trang đăng nhập và dashboard cơ bản.
- Danh sách, tạo mới và chi tiết ticket.
- Giao diện kỹ thuật viên và quản trị.
- Xử lý lỗi, loading, empty state và responsive.

**Kết quả:** người dùng có thể thực hiện toàn bộ luồng ticket trên giao diện.

### Giai đoạn 5 - Mở rộng sau MVP

- Upload/download tệp an toàn.
- Thông báo trong ứng dụng.
- Email tùy chọn.
- Đánh giá hài lòng.
- Cấu hình tự động đóng ticket đã resolved nếu cần.

**Kết quả:** trải nghiệm sử dụng đầy đủ hơn và có dữ liệu đánh giá chất lượng.

### Giai đoạn 6 - Dashboard và báo cáo

- Số liệu theo trạng thái, danh mục và mức ưu tiên.
- Hiệu suất theo kỹ thuật viên.
- Thời gian phản hồi và xử lý trung bình.
- Ticket quá hạn.
- Bộ lọc theo khoảng thời gian.
- Xuất dữ liệu nếu còn thời gian.

**Kết quả:** quản trị viên theo dõi được hoạt động hỗ trợ bằng số liệu.

### Giai đoạn 7 - Hoàn thiện và triển khai

- Bổ sung test cho các luồng quan trọng.
- Rà soát bảo mật và validation.
- Tối ưu truy vấn và tránh N+1 query.
- Docker hóa backend, frontend và PostgreSQL.
- Chuẩn hóa log và health check.
- Chuẩn bị dữ liệu demo, tài liệu API và kịch bản thuyết trình.

**Kết quả:** phiên bản ổn định có thể demo hoặc triển khai.

## 21. Ưu tiên MVP

Nếu thời gian môn học giới hạn, MVP nên tập trung vào:

1. Đăng nhập, refresh token, logout và ba vai trò hệ thống.
2. Quản lý người dùng, phòng ban, gán vai trò và danh mục.
3. Tạo, xem, lọc và phân trang ticket.
4. Phân công kỹ thuật viên.
5. Chuyển trạng thái đúng quy trình.
6. Bình luận và lịch sử thay đổi.
7. Dashboard với một số thống kê có ý nghĩa.

Permission động, file, notification, rating, SLA nâng cao và tích hợp bên thứ ba chỉ thực hiện sau khi luồng cốt lõi ổn định.

## 22. Rủi ro kỹ thuật và hướng xử lý

| Rủi ro | Ảnh hưởng | Hướng xử lý |
|---|---|---|
| Quyền chỉ được kiểm tra ở frontend | Lộ dữ liệu ticket | Kiểm tra quyền bằng JWT middleware, Policy/Gate và Controller. |
| Trả Eloquent Model trực tiếp | Lộ field và làm API phụ thuộc schema | Dùng API Resource. |
| Không lưu lịch sử | Không truy vết được xử lý | Tạo history trong cùng transaction với thay đổi. |
| Lưu refresh token dạng rõ | Lộ phiên đăng nhập khi database bị truy cập | Chỉ lưu hash, hỗ trợ thu hồi và xoay vòng token. |
| Truy vấn danh sách gây N+1 | API chậm | Dùng eager loading, query scope và chọn đúng cột dữ liệu. |
| Sửa schema thủ công | Môi trường không đồng nhất | Quản lý mọi thay đổi bằng Laravel Migration. |
| Mã ticket sinh từ `count + 1` | Trùng mã khi chạy đồng thời | Dùng sequence/database hoặc cơ chế atomic. |
| Priority enum không còn đáp ứng nghiệp vụ | Khó cấu hình SLA động | Chuyển priority thành bảng khi xuất hiện yêu cầu thực tế. |
| Scope quá lớn | Không hoàn thành đồ án | Hoàn thiện MVP trước các chức năng mở rộng. |

## 23. Tiêu chí hoàn thành một chức năng

Một chức năng được xem là hoàn thành khi:

- Yêu cầu và quyền truy cập đã được xác định.
- Database migration đã có nếu schema thay đổi.
- Backend dùng Form Request, API Resource, validation và xử lý exception chuẩn.
- Nghiệp vụ chính có unit test.
- Endpoint có integration/API test phù hợp.
- Frontend có đủ loading, empty, success và error state.
- API được mô tả trên OpenAPI/Swagger.
- Không làm lộ dữ liệu nhạy cảm và không phá vỡ quyền của vai trò khác.
- Chạy build và test thành công.
- README hoặc tài liệu liên quan được cập nhật khi có thay đổi thiết kế.

## 24. Các quyết định cần chốt trước khi triển khai sâu

- Kỹ thuật viên được xem ticket toàn bộ hệ thống hay chỉ ticket được giao/thuộc nhóm.
- Employee có được tự chọn `URGENT` hay mức này chỉ do bộ phận IT xác nhận.
- Thời gian cho phép mở lại ticket `RESOLVED` hoặc `CLOSED`.
- Có đưa SLA vào MVP hay chỉ chuẩn bị trường dữ liệu để mở rộng.
- Có tự động đóng ticket sau một số ngày ở trạng thái `RESOLVED` hay không.

Những quyết định này ảnh hưởng trực tiếp đến schema, API và phân quyền, vì vậy nhóm nên thống nhất trước khi xây dựng các use case tương ứng.

## 25. Kết luận

Laravel, React và PostgreSQL là bộ công nghệ phù hợp cho hệ thống IT Helpdesk vì đáp ứng tốt các yêu cầu về REST API, nghiệp vụ doanh nghiệp, phân quyền, giao diện quản trị và báo cáo. Hệ thống áp dụng kiến trúc Client-Server tách biệt: Laravel là RESTful API theo mô hình MC + API Resource, còn ReactJS là SPA độc lập quản lý toàn bộ UI/UX. Trọng tâm của dự án không nằm ở số lượng chức năng, mà ở việc xây dựng chắc chắn bốn phần: **vòng đời ticket, phân quyền theo dữ liệu, lịch sử xử lý và khả năng theo dõi bằng dashboard**.

Tài liệu này là định hướng ban đầu. Khi nghiệp vụ thay đổi, README, migration, API contract và test cần được cập nhật đồng bộ để tiếp tục phản ánh đúng trạng thái của dự án.
