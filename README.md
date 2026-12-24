# Hệ thống quản lý yêu cầu CNTT - IT Helpdesk Management System
thay doi test CI
## 1. Tổng quan

IT Helpdesk Management System là ứng dụng web nội bộ hỗ trợ doanh nghiệp tiếp nhận, phân loại, phân công, theo dõi và đánh giá các yêu cầu hỗ trợ công nghệ thông tin (ticket) của nhân viên.

Hệ thống hướng đến việc thay thế quy trình tiếp nhận yêu cầu qua tin nhắn, điện thoại hoặc email rời rạc bằng một quy trình tập trung, có trạng thái rõ ràng, có lịch sử xử lý và có thể thống kê. Qua đó, nhân viên biết yêu cầu của mình đang ở đâu, kỹ thuật viên quản lý được khối lượng công việc, còn quản trị viên có dữ liệu để đánh giá chất lượng hỗ trợ.

README mô tả thiết kế của cả Laravel API và React SPA. Mục 2 ghi nhận những gì đã có trong mã nguồn. Khi viết API hoặc tích hợp giao diện, dùng [đặc tả API](docs/API_SPECIFICATION.md) để tra quyền, request, response và mã lỗi của từng thao tác.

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

| Thành phần | Hiện có trong workspace | Việc cần làm tiếp |
|---|---|---|
| Backend | `BackEnd-LV` chạy Laravel 12 với PHP `^8.2`. Có 37 endpoint `/api/v1` cho xác thực JWT, quản trị, vòng đời ticket, Trợ lý IT và nhập Word. Swagger UI ở `/docs` trong môi trường local. | Dashboard và bốn thao tác mở rộng trong đặc tả API. |
| Cơ sở dữ liệu | Backend và cấu hình mẫu dùng PostgreSQL. Có migration cho chín bảng nghiệp vụ ở mục 10 và các bảng cache, queue. | Nếu database từng chạy migration Laravel mặc định, đối chiếu bảng `users` hiện có trước khi áp dụng bộ migration nghiệp vụ. |
| Chatbot RAG | Có ba bảng tri thức, API hỏi đáp/đọc nguồn, sáu bài mẫu và chuyển bản nháp sang ticket. Admin có màn hình tải Word `.docx`, xem trước, sửa và duyệt vào kho. pgvector `1.0.0` chạy trên PostgreSQL `18.6`. | Đặt API key và lập chỉ mục chế độ `openai` để bật embedding cùng sinh câu trả lời. Mặc định local dùng `search`, trích nguyên văn tài liệu. |
| Tài khoản | Seeder tạo dữ liệu danh mục, phòng ban, vai trò và tài khoản `admin` khi có `HELPDESK_ADMIN_PASSWORD`. | Tạo thêm tài khoản `EMPLOYEE` và `TECHNICIAN` qua API quản trị khi cần thử phân quyền. |
| Frontend | `FrontEnd-RJ` có giao diện React kết nối Laravel cho đăng nhập, quản lý ticket và quản trị theo vai trò. | Báo cáo chuyên sâu phụ thuộc vào các route dashboard đang được đề xuất. |
| Kiểm thử | Có kiểm thử tích hợp cho JWT, quản trị người dùng, vòng đời ticket và độ bao phủ OpenAPI. | Bổ sung các ca kiểm thử theo các chức năng tiếp theo. |

Các controller hiện đọc trực tiếp các trường API cho phép ghi. PostgreSQL áp dụng ràng buộc dữ liệu, còn middleware, Policy và controller xử lý xác thực, quyền và nghiệp vụ. Phòng ban và danh mục có controller riêng.

Trong lần rà soát này, chín migration nghiệp vụ và đặc tả API đang ở working tree, chưa được Git theo dõi. Khi chia sẻ phiên bản thiết kế, cần đưa các tệp này và thay đổi thay thế migration người dùng vào cùng phiên bản để người khác tái tạo đúng schema.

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

Hệ thống Helpdesk ghi nhận mỗi yêu cầu thành một ticket và theo dõi đến khi hoàn tất hoặc hủy.

### 3.3. Mục tiêu

- Xây dựng một cổng tiếp nhận yêu cầu CNTT tập trung.
- Chuẩn hóa quy trình tạo, phân công, phản hồi và hoàn tất ticket.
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
- Hủy yêu cầu của mình khi còn ở `NEW` hoặc `ASSIGNED`, kèm lý do. Nếu sự cố tiếp diễn sau khi ticket hoàn tất, tạo yêu cầu mới.

### 4.2. Kỹ thuật viên - TECHNICIAN

Là người tiếp nhận và xử lý yêu cầu CNTT.

- Xem các ticket được phân công. Hàng đợi ticket chưa có người nhận dùng phạm vi đề xuất ở mục 24.
- Không có chatbot và chức năng tạo yêu cầu ticket. Menu, nút tạo yêu cầu và URL trực tiếp đều bị chặn; backend từ chối API tương ứng. Tài khoản có vai trò ADMIN vẫn giữ quyền admin.
- Tiếp nhận ticket nếu có quyền.
- Cập nhật trạng thái và nội dung xử lý qua bình luận/ghi chú. Không sửa thông tin ticket (tiêu đề, mô tả, danh mục, ưu tiên, hạn xử lý), kể cả ticket do chính technician tạo; tài khoản có ADMIN giữ quyền sửa.
- Trao đổi với người gửi qua bình luận.
- Số bình luận chưa đọc hiển thị cạnh tiêu đề ở danh sách ticket, công việc, hàng đợi và yêu cầu gần đây, tự cập nhật theo lô qua `GET /api/v1/tickets/comment-updates`. Dùng chung mốc đã đọc với trang chi tiết; mở danh sách không đánh dấu đã đọc. Mỗi lần tối đa 100 ticket, chỉ trả số theo quyền xem và bỏ qua tin tự gửi.
- Chi tiết ticket tự cập nhật trao đổi mỗi 4 giây (15 giây khi tab bị ẩn). Nút **Tải lại ticket** hiển thị số tin chưa đọc theo quyền xem, bỏ qua tin do chính mình gửi. Đọc đầu danh sách mới nhất trên tab đang được chọn sẽ xóa số chưa đọc; nút tải lại đưa về trang tin mới và cuộn đến phần trao đổi. Giữ nguyên bản nháp và trang bình luận cũ khi có tin đến. Mốc đọc lưu riêng mỗi tài khoản/ticket trong tab bằng `sessionStorage`, giữ khi F5, chưa đồng bộ giữa tab hoặc thiết bị. Không cần cài thêm dịch vụ WebSocket hay tạo bảng dữ liệu.
- Ghi chú nội bộ dành riêng cho bộ phận hỗ trợ.
- Chuyển giao ticket cho kỹ thuật viên khác khi cần bằng danh sách thả xuống gồm các kỹ thuật viên đang hoạt động, loại trừ người đang phụ trách. Danh sách chỉ trả ID, tên và phòng ban qua `GET /api/v1/tickets/{id}/assignees` cho admin hoặc technician đang phụ trách ticket đang hoạt động.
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
| Tạo ticket | Có | Không | Có |
| Chatbot và đọc nguồn chatbot | Có | Không | Có |
| Xem ticket do mình tạo | Có | Có | Có |
| Xem ticket được phân công | Không | Có | Có |
| Xem toàn bộ ticket | Không | Không | Có |
| Bình luận công khai trên ticket đang hoạt động | Ticket mình tạo | Theo phạm vi tham gia | Có |
| Xem và tạo ghi chú nội bộ | Không | Theo phạm vi hỗ trợ | Có |
| Nhận hoặc chuyển giao ticket | Không | Theo chính sách hàng đợi ở mục 24 | Có |
| Sửa thông tin ticket | Ticket mình tạo ở NEW/ASSIGNED | Không | Ticket đang hoạt động |
| Thay đổi trạng thái ticket | Hủy ticket mình tạo ở `NEW` hoặc `ASSIGNED` | Theo phân công và mục 6 | Theo mục 6 |
| Quản lý người dùng và vai trò | Không | Không | Có |
| Quản lý phòng ban | Không | Không | Có |
| Quản lý danh mục | Không | Không | Có |
| Xem dashboard cá nhân | Có | Có | Có |
| Xem báo cáo toàn hệ thống | Không | Chỉ xem hiệu suất cá nhân | Có |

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
   - Số lượng ticket theo trạng thái, danh mục và mức ưu tiên. Đặc tả đã có API cho hai nhóm đầu. Cách trả số liệu theo mức ưu tiên còn cần bổ sung ở mục 24.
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
- Kho bài viết hướng dẫn và câu hỏi thường gặp. [Thiết kế đề xuất cho Trợ lý IT sử dụng RAG](docs/CHATBOT_RAG.md)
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
| Bảo mật | Trong API nghiệp vụ `/api/v1`, chỉ login và refresh được gọi khi chưa có access token. Backend kiểm tra quyền và lưu mật khẩu cùng token dài hạn dưới dạng hash. |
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
    [*] --> NEW: Tạo ticket
    NEW --> ASSIGNED: Gán kỹ thuật viên
    NEW --> CANCELLED: Người gửi hoặc admin hủy
    ASSIGNED --> IN_PROGRESS: Bắt đầu xử lý
    ASSIGNED --> NEW: Hủy phân công
    IN_PROGRESS --> WAITING_FOR_USER: Cần thêm thông tin
    WAITING_FOR_USER --> IN_PROGRESS: Tiếp tục xử lý
    IN_PROGRESS --> COMPLETED: Hoàn tất xử lý
    ASSIGNED --> CANCELLED: Người gửi hoặc admin hủy
    IN_PROGRESS --> CANCELLED: Admin hủy
    WAITING_FOR_USER --> CANCELLED: Admin hủy
    CANCELLED --> [*]
    COMPLETED --> [*]
```

### 6.2. Ý nghĩa trạng thái

| Trạng thái | Ý nghĩa |
|---|---|
| `NEW` | Ticket vừa được tạo, chưa có người phụ trách. |
| `ASSIGNED` | Ticket đã được phân công nhưng kỹ thuật viên chưa bắt đầu xử lý. |
| `IN_PROGRESS` | Kỹ thuật viên đang xử lý. |
| `WAITING_FOR_USER` | Đang chờ người gửi cung cấp thêm thông tin. |
| `COMPLETED` | Đã hoàn tất xử lý. Backend ghi thời điểm hoàn tất vào `resolved_at`. |
| `CANCELLED` | Ticket bị hủy và không tiếp tục xử lý. |

### 6.3. Mức độ ưu tiên gợi ý

| Mức độ | Diễn giải | Ví dụ |
|---|---|---|
| `LOW` | Ảnh hưởng nhỏ, có giải pháp tạm thời. | Cài thêm phần mềm không khẩn cấp. |
| `MEDIUM` | Ảnh hưởng đến công việc của một người hoặc nhóm nhỏ. | Không sử dụng được máy in phòng ban. |
| `HIGH` | Công việc quan trọng bị gián đoạn. | Người dùng không đăng nhập được hệ thống nghiệp vụ. |
| `URGENT` | Sự cố nghiêm trọng, ảnh hưởng diện rộng hoặc hoạt động kinh doanh. | Mất mạng toàn công ty, dịch vụ chính ngừng hoạt động. |

MVP dùng bốn giá trị cố định này trong API và enum Laravel. Bảng cấu hình mức ưu tiên và SLA thuộc phạm vi mở rộng.

### 6.4. Quy tắc nghiệp vụ quan trọng

- Mỗi ticket phải có đúng một người tạo, một danh mục và một mức ưu tiên.
- Một ticket có thể chưa có kỹ thuật viên khi mới tạo, nhưng chỉ có tối đa một người phụ trách chính tại một thời điểm.
- Phân công từ `NEW` đồng thời đặt người phụ trách và chuyển sang `ASSIGNED`. Hủy phân công từ `ASSIGNED` đồng thời xóa người phụ trách và đưa ticket về `NEW`. Hai thao tác này đi qua endpoint `/assignee`. Khi hai kỹ thuật viên cùng nhận một ticket, chỉ một lượt nhận thành công. Kiểm tra lại trạng thái và quyền tại thời điểm ghi, cập nhật ticket và lịch sử trong cùng transaction.
- Người dùng thông thường chỉ được xem ticket do mình tạo, trừ khi được cấp quyền khác.
- Kỹ thuật viên xem được ticket mình tạo hoặc được giao. Phạm vi hàng đợi ticket chưa nhận cần chốt ở mục 24.
- Chỉ kỹ thuật viên hoặc quản trị viên được tạo ghi chú nội bộ.
- Người gửi không được chỉnh sửa nội dung gốc sau khi ticket đã bắt đầu xử lý; thông tin bổ sung được gửi dưới dạng bình luận.
- Hủy ticket phải có lý do. Người gửi được hủy ticket của mình ở `NEW` hoặc `ASSIGNED`. Admin được hủy ở mọi trạng thái đang hoạt động. Quyền hủy của kỹ thuật viên còn chờ quyết định ở mục 24.
- `COMPLETED` và `CANCELLED` là trạng thái cuối, chỉ cho phép đọc ticket, trao đổi và lịch sử theo quyền. Sự cố tiếp diễn được ghi nhận bằng ticket mới.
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
IT-HelpDeskManagement/
|-- README.md
|-- docs/API_SPECIFICATION.md          # Hợp đồng API dự kiến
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
|   `-- composer.json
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
| PHP `^8.2` | Ngôn ngữ backend | Yêu cầu của Composer |
| Laravel 12.69.1 | Web framework và nền tảng ứng dụng | Đã có |
| Laravel Routing và Controller | Xây dựng REST API | Đã có |
| Eloquent ORM / Query Builder | Ánh xạ và truy cập dữ liệu | Đã có |
| Form Request Validation | Kiểm tra dữ liệu đầu vào | Đã có trong framework |
| Middleware, Policies và Gates | Xác thực và phân quyền | Đã có trong framework |
| API Resources | Chuẩn hóa JSON response | Đã có trong framework |
| PostgreSQL PDO Driver | Kết nối PostgreSQL | Cần cấu hình |
| `firebase/php-jwt` | Access token và refresh token cho xác thực SPA | Đã có |
| Laravel Migration | Quản lý phiên bản schema | Đã có trong framework |
| OpenAPI và `swagger-api/swagger-ui` | Tài liệu và giao diện thử API local | Đã có |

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

React và Vite đã được khai báo trong `FrontEnd-RJ/package.json`. Các thư viện giao diện, điều hướng, quản lý dữ liệu và kiểm thử còn lại là lựa chọn dự kiến.

### 9.3. Cơ sở dữ liệu và hạ tầng

| Công nghệ | Vai trò |
|---|---|
| PostgreSQL | Cơ sở dữ liệu quan hệ chính |
| pgvector | Extension PostgreSQL lưu và tìm kiếm vector embedding cho RAG. Môi trường local đã bật phiên bản `1.0.0`. |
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
| Node.js `node:test` và `node:assert/strict` | Unit test frontend cho phiên đăng nhập, quyền, phân trang và mốc đọc bình luận; chạy bằng `npm test` |
| React Testing Library | Dự kiến bổ sung khi kiểm thử component; hiện chưa cài đặt |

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

Bộ migration nghiệp vụ hiện có trong [thư mục migrations](BackEnd-LV/database/migrations). Migration cache và queue tạo các bảng hạ tầng riêng. Bộ migration hiện tại chưa tạo bảng `sessions` mà `.env.example` cần khi dùng `SESSION_DRIVER=database`. Mục 15 hướng dẫn dùng session file khi chạy bộ khung trên máy cá nhân.

Phần chatbot bổ sung `knowledge_articles`, `knowledge_article_versions` và `knowledge_chunks` trong cùng database, đưa tổng số bảng nghiệp vụ lên 12. Migration `2026_12_13_000001_create_knowledge_tables.php` tạo ba bảng cùng ràng buộc và chỉ mục GIN trên PostgreSQL. Cấu trúc nằm ở mục 10.6. SQLite phục vụ kiểm thử cô lập, còn truy vấn vector và full-text được kiểm tra trên PostgreSQL.

Các dữ liệu có tập giá trị nhỏ và ít thay đổi được lưu bằng enum trong mã nguồn:

- `TicketPriority`: `LOW`, `MEDIUM`, `HIGH`, `URGENT`.
- `TicketStatus`: `NEW`, `ASSIGNED`, `IN_PROGRESS`, `WAITING_FOR_USER`, `COMPLETED`, `CANCELLED`.

Ba vai trò hệ thống `EMPLOYEE`, `TECHNICIAN`, `ADMIN` được lưu trong bảng `roles`. Quyền của từng role được định nghĩa bằng middleware và Laravel Policy/Gate; chưa cần bảng permission riêng. README và mã nguồn sử dụng thống nhất ba giá trị này, không thêm tiền tố `ROLE_`.

Các nguyên tắc chung:

- PostgreSQL là hệ quản trị cơ sở dữ liệu chính.
- Khóa chính dùng `BIGINT` tự tăng.
- Các bảng dùng timestamp theo ERD. Ví dụ, `roles` không có timestamp, `user_roles` có `assigned_at`, còn `ticket_histories` và `refresh_tokens` chỉ có `created_at`. Khi viết model, cấu hình Eloquent tương ứng.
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
        varchar phone
        boolean is_active
        timestamp last_login_at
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

Migration hiện tạo cấu trúc bảng. Seeder ở mục 16 sẽ khởi tạo ba tên vai trò cố định để Policy và dữ liệu dùng chung một bộ giá trị.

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
| `first_responded_at` | `TIMESTAMPTZ` | Mốc phản hồi đầu tiên, có thể null. Sự kiện dùng để ghi mốc cần chốt ở mục 24. |
| `resolved_at` | `TIMESTAMPTZ` | Ghi khi chuyển sang `COMPLETED`, API trả `resolvedAt`. |
| `closed_at` | `TIMESTAMPTZ` | Cột nullable còn trong migration. Để null trong MVP, API không xuất trường này. |
| `due_at` | `TIMESTAMPTZ` | Hạn xử lý tùy chọn do người có quyền đặt. Ticket đang hoạt động có hạn trước thời điểm truy vấn được tính là quá hạn. |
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

Backend lọc ghi chú nội bộ theo quyền trên ticket trước khi phân trang và đếm tổng. Áp dụng cùng phạm vi cho lịch sử để nội dung ghi chú không lộ qua timeline.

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

### 10.6. Thiết kế ba bảng cho chatbot RAG

Kho tri thức dùng chung database PostgreSQL với hệ thống ticket. Bài viết có danh tính ổn định, mỗi lần duyệt nội dung có một phiên bản, mỗi phiên bản được chia thành nhiều đoạn để truy xuất. Các cấu trúc dưới đây đã được triển khai bằng Laravel Migration. Quy trình hỏi đáp và chuyển sang ticket được mô tả trong [đặc tả chatbot RAG](docs/CHATBOT_RAG.md).

#### 10.6.1. `knowledge_articles` - Bài viết và quyền đọc

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính tự tăng. |
| `code` | `VARCHAR(50)` | Mã duy nhất, ổn định qua các phiên bản để nhận diện bài. |
| `category_id` | `BIGINT` | FK đến `categories`, có thể null nếu bài áp dụng chung. |
| `visibility` | `VARCHAR(30)` | Bắt buộc, một trong `ALL_AUTHENTICATED` hoặc `SUPPORT_ONLY`. Giá trị khởi tạo đề xuất là `SUPPORT_ONLY`, người duyệt chọn phạm vi khi công bố. |
| `published_version_id` | `BIGINT` | Phiên bản đang công bố, có thể null khi bài chưa xuất bản. Phải thuộc chính bài này và đã sẵn sàng truy xuất. |
| `created_by` | `BIGINT` | FK đến `users`, người tạo bài. |
| `withdrawn_at` | `TIMESTAMPTZ` | Có thể null. Khi có giá trị, bài đã bị thu hồi và được loại khỏi truy xuất. |
| `created_at`, `updated_at` | `TIMESTAMPTZ` | Thời điểm tạo và cập nhật thông tin bài. |

Phạm vi `ALL_AUTHENTICATED` cho phép người dùng có quyền chatbot đọc bài sau khi đăng nhập. `SUPPORT_ONLY` giữ nhãn dành cho bộ phận hỗ trợ; với phân quyền hiện tại, chỉ admin được tra cứu nhóm này qua chatbot. API hỏi đáp và đọc nguồn từ chối tài khoản có TECHNICIAN mà không có ADMIN trước khi tra cứu tài liệu. Backend đọc quyền từ bài và vai trò hiện hành ở cả bước tìm kiếm lẫn bước mở nguồn trích dẫn.

#### 10.6.2. `knowledge_article_versions` - Nội dung và trạng thái lập chỉ mục

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính tự tăng. |
| `article_id` | `BIGINT` | FK đến `knowledge_articles`, bắt buộc. |
| `version_number` | `INTEGER` | Số phiên bản dương, duy nhất trong một bài. |
| `title` | `VARCHAR(200)` | Tiêu đề của phiên bản được dùng khi hiển thị và trích dẫn. |
| `content` | `TEXT` | Nội dung hướng dẫn dạng Markdown, bắt buộc. |
| `keywords` | `JSONB` | Mảng từ khóa, mã lỗi, tên sản phẩm. Mặc định `[]`. |
| `applies_to` | `JSONB` | Điều kiện áp dụng như hệ điều hành, thiết bị, phiên bản phần mềm. Mặc định `{}`. |
| `content_hash` | `CHAR(64)` | SHA-256 của toàn bộ dữ liệu đầu vào lập chỉ mục, gồm tiêu đề, nội dung, từ khóa và điều kiện áp dụng đã chuẩn hóa. |
| `status` | `VARCHAR(20)` | Một trong `DRAFT` hoặc `APPROVED`. |
| `index_status` | `VARCHAR(20)` | Một trong `PENDING`, `PROCESSING`, `READY`, `FAILED`. Theo dõi tác vụ chia đoạn và tạo embedding. |
| `created_by` | `BIGINT` | FK đến `users`, người biên soạn phiên bản. |
| `approved_by` | `BIGINT` | FK đến `users`, có thể null khi còn nháp. Bắt buộc với phiên bản đã duyệt. |
| `approved_at` | `TIMESTAMPTZ` | Thời điểm duyệt, bắt buộc khi `status=APPROVED`. |
| `indexed_at` | `TIMESTAMPTZ` | Thời điểm mọi đoạn đã lập chỉ mục thành công, bắt buộc khi `index_status=READY`. |
| `source_filename` | `VARCHAR(255)`, nullable | Tên file Word do admin tải, phục vụ đối chiếu nguồn. |
| `source_sha256` | `CHAR(64)`, nullable | Checksum file Word gốc để kiểm tra lần tải được thử lại. |
| `import_key` | `UUID`, nullable, unique | Mã lần tải. Gửi lại cùng mã và cùng file nhận lại cùng bản nháp. |
| `import_warnings` | `JSON`, nullable | Thông báo về ảnh, chú thích, sửa đổi hoặc các thành phần cần admin đối chiếu. |
| `created_at`, `updated_at` | `TIMESTAMPTZ` | Thời điểm tạo và cập nhật phiên bản. |

Sau khi duyệt, thay đổi dữ liệu đầu vào lập chỉ mục tạo phiên bản mới để truy vết đúng nội dung đã dùng. Người duyệt là `ADMIN`. Thông tin người biên soạn và người duyệt do backend lấy từ phiên đăng nhập. Tác vụ queue cập nhật riêng trạng thái lập chỉ mục và chỉ công bố sau khi toàn bộ đoạn đã sẵn sàng.

#### 10.6.3. `knowledge_chunks` - Đoạn tài liệu và vector embedding

| Trường | Kiểu gợi ý | Ràng buộc / ý nghĩa |
|---|---|---|
| `id` | `BIGINT` | Khóa chính tự tăng. |
| `article_version_id` | `BIGINT` | FK đến `knowledge_article_versions`, bắt buộc. |
| `chunk_index` | `INTEGER` | Thứ tự đoạn từ 0 trong phiên bản. |
| `section_key` | `VARCHAR(150)` | Mã đề mục để mở đúng vị trí trong nguồn. Nhiều đoạn có thể cùng đề mục. |
| `section_title` | `VARCHAR(200)` | Tiêu đề đề mục hiển thị bên cạnh trích dẫn. |
| `content` | `TEXT` | Văn bản của đoạn sau khi chia, bắt buộc. |
| `embedding` | `VECTOR(1536)`, nullable | Vector do mô hình embedding tạo. Chế độ `search` để null, chế độ `openai` lập chỉ mục vector 1.536 chiều. |
| `embedding_model` | `VARCHAR(100)` | Định danh mô hình tạo vector, bắt buộc để bảo đảm câu hỏi và tài liệu dùng cùng mô hình. |
| `search_vector` | `TSVECTOR` | Worker tạo dữ liệu tìm từ khóa từ tiêu đề, đề mục, từ khóa và nội dung đã chuẩn hóa dấu tiếng Việt trong cùng phiên bản. |
| `created_at` | `TIMESTAMPTZ` | Thời điểm tạo đoạn. |

Tìm kiếm kết hợp kết quả từ khóa và kết quả vector rồi chọn các đoạn phù hợp. Độ dài vector câu hỏi phải khớp `VECTOR(1536)` và định danh mô hình phải khớp các đoạn được tìm. Khi thay mô hình hoặc cách chia đoạn, lập chỉ mục lại qua phiên bản mới và chuyển phiên bản công bố sau khi hoàn tất. Nếu đổi số chiều, cần migration tương ứng cho cột vector và chỉ mục.

#### 10.6.4. Quan hệ, ràng buộc và chỉ mục

```mermaid
erDiagram
    CATEGORIES o|--o{ KNOWLEDGE_ARTICLES : classifies
    USERS ||--o{ KNOWLEDGE_ARTICLES : creates
    KNOWLEDGE_ARTICLES ||--o{ KNOWLEDGE_ARTICLE_VERSIONS : contains
    USERS ||--o{ KNOWLEDGE_ARTICLE_VERSIONS : authors
    USERS o|--o{ KNOWLEDGE_ARTICLE_VERSIONS : approves
    KNOWLEDGE_ARTICLE_VERSIONS ||--o{ KNOWLEDGE_CHUNKS : contains
```

| Thành phần | Ràng buộc / chỉ mục đề xuất |
|---|---|
| Danh tính bài | `UNIQUE(code)` trên `knowledge_articles`. |
| Số phiên bản | `UNIQUE(article_id, version_number)`, `CHECK(version_number > 0)`. |
| Phiên bản công bố | Tạo FK sau khi cả hai bảng bài và phiên bản đã tồn tại. Dùng FK ghép `(id, published_version_id)` đến `(article_id, id)` của bảng phiên bản cùng `UNIQUE(article_id, id)` để bảo đảm phiên bản thuộc đúng bài. |
| Thứ tự đoạn | `UNIQUE(article_version_id, chunk_index)`, `CHECK(chunk_index >= 0)`. |
| Giá trị trạng thái | Dùng enum trong Laravel kết hợp `CHECK` cho `visibility`, `status`, `index_status` và các cặp trạng thái/thời điểm bắt buộc. |
| Tìm kiếm từ khóa | GIN trên `search_vector`. Khởi đầu thử nghiệm với cấu hình văn bản `simple` để giữ mã lỗi và từ sản phẩm, đo lại chất lượng trên câu hỏi tiếng Việt. |
| Tìm kiếm ngữ nghĩa | Khởi đầu bằng tìm cosine chính xác trên tập bài nhỏ. Bổ sung HNSW với `vector_cosine_ops` khi kết quả đo cho thấy cần tối ưu. |
| Tra cứu quan hệ | B-tree cho `category_id`, `article_id`, `article_version_id` và các FK người dùng theo nhu cầu truy vấn. |

Điều kiện lấy đoạn là bài còn hiệu lực, người dùng có quyền đọc, phiên bản khớp `published_version_id`, `status=APPROVED` và `index_status=READY`. Áp dụng điều kiện này cho cả truy vấn từ khóa lẫn vector, đồng thời kiểm tra lại khi mở nguồn. Nếu sử dụng HNSW, đo lại số kết quả hợp lệ sau lọc quyền để hiệu chỉnh truy vấn.

Worker lập chỉ mục được chạy sau khi transaction duyệt bài đã commit. Khóa xử lý theo phiên bản, dùng ràng buộc thứ tự đoạn để xử lý retry và kiểm tra hash, mô hình trước khi tái sử dụng kết quả. Khi công bố, khóa bản ghi bài, xác nhận quyền công bố và độ đầy đủ của các đoạn trong cùng transaction. Tác vụ của phiên bản cũ hoàn thành muộn phải giữ nguyên phiên bản mới hơn đã công bố. Thu hồi bài hoặc thu hẹp quyền đọc có hiệu lực ngay ở điều kiện truy xuất.

### 10.7. Database local và hai kết nối pgAdmin

Kết quả kiểm tra ngày 13/12/2026 qua cấu hình Laravel và dịch vụ Windows xác nhận backend kết nối `127.0.0.1:5432`, database `IT-helpdeskManagement`, PostgreSQL `18.6`. Dịch vụ là `postgresql-x64-18`, thư mục dữ liệu `F:\posgresql\data`. Extension `vector` có phiên bản `1.0.0`.

Trong cấu hình pgAdmin của máy phát triển, hai kết nối có tên `PostgreSQL 17` và `PostgreSQL 18` đều dùng host `localhost`, port `5432`. Vì cùng trỏ đến dịch vụ PostgreSQL 18 ở địa chỉ đó, hai mục cùng hiển thị database `IT-helpdeskManagement`. Tên kết nối là nhãn người dùng đặt trong pgAdmin. Có thể đổi nhãn `PostgreSQL 17` để phản ánh đúng server thực tế. [Cách pgAdmin đặt tên và cấu hình host/port](https://www.pgadmin.org/docs/pgadmin4/latest/server_dialog.html)

Khi kiểm tra môi trường khác, nhận diện server bằng host, port và kết quả truy vấn bên dưới. Các PostgreSQL instance độc lập có thể chứa database trùng tên và dữ liệu riêng. [Tổ chức database trong PostgreSQL](https://www.postgresql.org/docs/18/managing-databases.html)

```sql
SELECT current_database() AS database_name,
       current_setting('server_version') AS server_version,
       inet_server_addr() AS server_address,
       inet_server_port() AS server_port;
```

## 11. Thiết kế REST API dự kiến

### 11.1. Quy ước chung

Hợp đồng chi tiết gồm 32 endpoint chính. Mục 10 của đặc tả còn ghi bốn endpoint bổ sung cho hồ sơ, danh mục và xóa phòng ban trống. Khi làm màn hình sửa hồ sơ hoặc quản lý danh mục, cần tính cả các thao tác bổ sung tương ứng. [Đặc tả API](docs/API_SPECIFICATION.md)

Swagger mô tả 37 endpoint đã triển khai, bao gồm danh sách người nhận bàn giao, số bình luận chưa đọc theo lô, hỏi đáp, đọc nguồn và năm thao tác nhập/duyệt Word dành cho admin. [OpenAPI](BackEnd-LV/docs/openapi.yaml)

- Base URL: `/api/v1`.
- Dữ liệu trao đổi: `application/json`.
- Tên tài nguyên dùng danh từ số nhiều, ví dụ `/tickets`.
- Sử dụng đúng HTTP method và status code.
- Thời gian trả về theo chuẩn ISO 8601.
- API danh sách dùng `page` bắt đầu từ 0, mặc định `size=20`, tối đa 100. Nếu dùng paginator của Laravel, backend chuyển sang trang bắt đầu từ 1 khi truy vấn và chuyển lại khi trả JSON.
- Tên trường JSON dùng camelCase, tên cột dùng snake_case. Dữ liệu không hợp lệ trả `422`. JSON sai cú pháp trả `400`.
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
- `GET /api/v1/tickets/{id}/comments` trả danh sách comments có phân trang theo quyền đọc ghi chú nội bộ trên ticket ở mục 10.3.7.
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
| `GET/POST` | `/api/v1/categories` | Admin quản trị. Form tạo ticket của mọi vai trò cần đọc được danh mục đang hoạt động qua GET. |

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
  "timestamp": "2026-08-20T03:15:30Z"
}
```

Các mã lỗi nghiệp vụ nên ổn định, ví dụ `TICKET_NOT_FOUND`, `INVALID_STATUS_TRANSITION`, `ACCOUNT_DISABLED`, `ACCESS_DENIED`, để frontend không phải phụ thuộc vào nội dung câu thông báo.

## 12. Thiết kế frontend

### 12.1. Màn hình chính

- Đăng nhập.
- Đổi mật khẩu khi đã đăng nhập. Khôi phục mật khẩu bị quên thuộc phạm vi mở rộng.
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
- React lưu cặp token trong `sessionStorage` của tab để giữ đăng nhập khi tải lại trang. Khi khởi động, xác minh hồ sơ và quyền qua `GET /auth/me`, refresh nếu access token hết hạn. Workspace chỉ mở sau khi khôi phục thành công. Nếu API tạm mất kết nối, giữ token để người dùng thử lại; token không hợp lệ hoặc tài khoản bị khóa được xóa khỏi phiên frontend.
- Khi access token hết hạn, frontend dùng refresh token để yêu cầu token mới.
- Mỗi lần refresh hợp lệ thu hồi token cũ và cấp token mới trong cùng transaction. Hai request đồng thời dùng cùng token chỉ được cấp tối đa một cặp token mới.
- Logout thu hồi refresh token trong database và xóa token ở frontend.
- Đổi mật khẩu hoặc khóa tài khoản phải thu hồi toàn bộ refresh token của tài khoản. Backend kiểm tra trạng thái hoạt động và quyền hiện tại khi xử lý mỗi request. Đặc tả logout thu hồi refresh token. Nếu cần vô hiệu hóa ngay cả access token đang còn hạn sau logout hoặc đổi mật khẩu, phải chốt cơ chế trước khi triển khai JWT.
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
SESSION_DRIVER=file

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

`FRONTEND_URL` giới hạn origin của React SPA. Hai biến TTL của JWT tính bằng phút. Trong `local`, ứng dụng dùng khóa ký dẫn xuất từ `APP_KEY` khi `JWT_SECRET` để trống. Môi trường triển khai cần đặt `JWT_SECRET` ngẫu nhiên, dài ít nhất 32 byte.

Môi trường Laravel gợi ý:

- `local`: phát triển trên máy cá nhân, bật debug có kiểm soát.
- `testing`: dùng SQLite tạm thời hoặc PostgreSQL test độc lập.
- `production`: đặt `APP_DEBUG=false`, không hiển thị stack trace và nhận toàn bộ secret từ biến môi trường.

## 15. Hướng dẫn chạy dự án

Các bước dưới đây khởi động API Laravel trên PostgreSQL, Swagger UI và giao diện mẫu React.

### 15.1. Yêu cầu

- PHP 8.2 trở lên.
- Composer 2.
- PHP extension `pdo_sqlite` cho kiểm thử SQLite, `pdo_pgsql` cho PostgreSQL, `zip` và `dom` cho nhập tài liệu Word.
- PostgreSQL khi chạy migration trên cơ sở dữ liệu đích.
- Node.js `^20.19.0 || >=22.12.0` theo Vite trong lockfile, cùng npm.
- Docker Desktop là tùy chọn nếu dùng Docker Compose.

### 15.2. Backend

Mở PowerShell tại thư mục gốc của dự án. Với bản sao mới, tạo `.env` và application key một lần.

```powershell
cd BackEnd-LV
composer install
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
```

Điền kết nối PostgreSQL trong `.env` theo mục 14. Nếu đã cấu hình PostgreSQL, dùng ngay cấu hình hiện tại. Nếu `APP_KEY` còn trống, chạy `php artisan key:generate`. Đặt `APP_ENV=local` để mở Swagger.

Đặt `HELPDESK_ADMIN_PASSWORD` trong `.env` local bằng mật khẩu riêng từ 8 ký tự đến 72 byte để tạo admin lần đầu. Có thể bỏ biến đó sau khi seed thành công. Với database đang dùng bảng `users` của Laravel mặc định, cần chuẩn bị chuyển đổi dữ liệu trước khi áp dụng migration nghiệp vụ.

```powershell
php artisan config:clear
php artisan migrate
php artisan db:seed
php artisan serve
```

Mở [Swagger UI](http://localhost:8000/docs) và chọn `POST /auth/login` → **Try it out**. Gửi `login` là `admin` và `password` là mật khẩu đã đặt. Sao chép giá trị `data.accessToken`, chọn **Authorize** và dán token vào ô nhập. Có thể thử `GET /auth/me`, `GET /categories` rồi dùng ID danh mục để gọi `POST /tickets`. Kiểm tra trạng thái ứng dụng tại [health check Laravel](http://localhost:8000/up).

Chạy kiểm thử:

```powershell
composer test:unit     # Unit thuần PHP, không khởi động Laravel và không kết nối database
composer test:feature  # API/integration với SQLite :memory: theo phpunit.xml
composer test          # Toàn bộ Unit + Feature
```

Có thể chạy trực tiếp `php vendor/bin/phpunit --testsuite=Unit` hoặc `php artisan test`. Các lệnh trên chạy từ `BackEnd-LV`. Xem phạm vi từng bộ test ở [mục 17](#17-chiến-lược-kiểm-thử).

Kiểm tra định dạng mã nguồn:

```powershell
.\vendor\bin\pint --test
```

### 15.3. Frontend

Mở PowerShell thứ hai tại thư mục gốc của dự án.

```powershell
cd FrontEnd-RJ
npm ci
npm run dev
```

Địa chỉ local:

- Frontend: `http://localhost:5173`.
- API tại `http://localhost:8000/api/v1`.
- [Swagger UI](http://localhost:8000/docs) và [OpenAPI YAML](http://localhost:8000/docs/openapi.yaml).

Vite chuyển các yêu cầu `/api/v1` đến Laravel ở cổng 8000. Nếu đổi cổng hoặc triển khai hai ứng dụng khác origin, xem [hướng dẫn cấu hình frontend](FrontEnd-RJ/README.md).

## 16. Dữ liệu khởi tạo

Seeder tạo phòng ban, vai trò và danh mục trước khi khởi tạo tài khoản. Chạy lại seeder giữ nguyên các mã và mật khẩu admin hiện có.

- Ba vai trò: `EMPLOYEE`, `TECHNICIAN`, `ADMIN`.
- Một số phòng ban mẫu: IT, Nhân sự, Kế toán, Kinh doanh.
- Một số danh mục cơ bản: Phần cứng, Phần mềm, Mạng, Tài khoản, Email, Máy in.
- Tài khoản `admin` (`admin@helpdesk.local`) thuộc phòng IT và có vai trò `ADMIN` khi đặt `HELPDESK_ADMIN_PASSWORD` trước lần seed đầu tiên.

Để thêm dữ liệu chạy thử trong môi trường local, chạy seeder mặc định để tạo danh mục, phòng ban và vai trò. Sau đó, đặt `HELPDESK_DEMO_EMPLOYEE_PASSWORD`, `HELPDESK_DEMO_TECHNICIAN_PASSWORD` và `HELPDESK_DEMO_ADMIN_PASSWORD` cho lần tạo tài khoản mẫu đầu tiên, rồi chạy `php artisan db:seed --class=HelpdeskDemoSeeder` trong `BackEnd-LV`. Seeder tạo các tài khoản `demo.employee`, `demo.technician`, `demo.admin` và các ticket `DEMO-01` đến `DEMO-07`. Khi chạy lại, mật khẩu và tiến độ ticket đã có được giữ nguyên.

Seeder cũng bổ sung ba kỹ thuật viên `demo.technician02` đến `demo.technician04` thuộc phòng IT và sáu nhân viên `demo.employee02` đến `demo.employee07`. Nhân viên 02–03 thuộc Nhân sự, 04–05 thuộc Kế toán, 06–07 thuộc Kinh doanh. Email dùng dạng `<username>@example.test`. Các tài khoản mới dùng mật khẩu theo biến môi trường tương ứng với vai trò ở lần tạo đầu tiên. Tài khoản hiện có được kiểm tra và tái sử dụng khi chạy lại.

Bốn mức ưu tiên được khai báo bằng enum trong mã nguồn, không tạo bản ghi database ở MVP.

Không commit mật khẩu admin thật vào migration hoặc README.

## 17. Chiến lược kiểm thử

[Bảng đối chiếu test case với mã kiểm thử](docs/TEST_CASE_TRACEABILITY.md) nối mã `TC-*` trong bảng Excel với bài test Laravel, React và các bước cần quan sát khi demo.

GitHub Actions đã được cấu hình trong [`.github/workflows/ci.yml`](.github/workflows/ci.yml), chạy khi push vào `quangdh`, mở/cập nhật PR có nhánh đích `quangdh` hoặc chạy thủ công. Ba job kiểm tra Laravel PHPUnit, React lint/test/build và Docker với PostgreSQL/pgvector chạy song song. Báo cáo JUnit và bản build React được lưu trong 7 ngày. Khi cả ba job đạt, lượt push hoặc chạy thủ công trên `quangdh` tiếp tục deploy Render, kiểm tra API/đăng nhập/RAG, deploy Vercel và xác nhận đúng commit, nếu `STAGING_DEPLOY_ENABLED=true`. PR chỉ chạy kiểm tra. Xem [hướng dẫn CI/CD, trigger và đọc kết quả](docs/CI_CD.md).

### 17.1. Unit test

Đã triển khai trong `BackEnd-LV/tests/Unit`, kế thừa `PHPUnit\Framework\TestCase`. Bộ này không khởi động Laravel, không tạo database, không gọi HTTP/OpenAI. Các Model được tạo trong bộ nhớ và nạp sẵn quan hệ vai trò.

| File test | Quy tắc được kiểm tra |
|---|---|
| `Models/TicketStatusTest.php` | Toàn bộ 36 cặp chuyển trạng thái, trạng thái đầu/cuối và chặn sửa ticket đã hoàn tất/hủy với mã lỗi `TICKET_NOT_EDITABLE` |
| `Models/UserRoleTest.php` | Employee/admin được tạo yêu cầu và dùng chatbot; technician bị chặn, kể cả khi có EMPLOYEE; ADMIN được ưu tiên |
| `Policies/TicketPolicyTest.php` | Xem/sửa/bình luận công khai và nội bộ, tự nhận, bàn giao, bỏ phân công, đổi trạng thái theo vai trò/người gửi/người phụ trách; mất quyền sau bàn giao |
| `Rag/RagTextTest.php` | Chuẩn hóa tiếng Việt, biến thể Wi-Fi, giữ mã lỗi, ẩn bí mật kể cả khi xử lý lặp, bỏ metadata khỏi câu trả lời, chia văn bản Unicode tối đa 2.400 ký tự theo đề mục |
| `Rag/KnowledgeRankerTest.php` | Câu hỏi VPN chọn hướng dẫn kết nối, chỉ dùng bài lỗi 809 khi có mã lỗi; loại chunk chỉ có tiêu đề, câu hỏi chung chung/không liên quan; xếp hạng theo đề mục/metadata, tín hiệu semantic, thứ tự ổn định và tối đa 5 nguồn |
| `Rag/AnswerValidatorTest.php` | Các outcome hợp lệ, 1–10 phần trả lời, văn bản tối đa 5.000 ký tự Unicode, bắt buộc nguồn cho `answered`, từ chối nguồn bịa hoặc cấu trúc sai |

`KnowledgeRanker` được tách từ `KnowledgeSearch`, `AnswerValidator` được tách từ `Assistant` để kiểm thử độc lập; Laravel tự inject hai lớp này. Điểm số và quy tắc chọn nguồn được giữ nguyên. Dữ liệu RAG trong test là dữ liệu giả, không đọc tài liệu người dùng đã tải lên.

Lưu ý: `TicketPolicy` kiểm tra quyền; `TicketStatus` kiểm tra chuyển trạng thái; `Ticket::ensureEditable()` chặn thao tác trên ticket kết thúc. Phân công/bỏ phân công dùng endpoint assignee riêng, không phải chuyển `NEW → ASSIGNED` qua endpoint status.

### 17.2. Persistence test

- Kiểm tra truy vấn lọc ticket theo nhiều điều kiện.
- Kiểm tra phân trang và sắp xếp.
- Kiểm tra unique constraint và foreign key.
- Kiểm tra hai lượt tự nhận cùng một ticket trên PostgreSQL. Chỉ một kỹ thuật viên nhận thành công và lịch sử khớp với người thực sự được giao.
- Có thể dùng SQLite cho test nhanh; các truy vấn phụ thuộc PostgreSQL phải được kiểm tra lại trên PostgreSQL test độc lập.

### 17.3. Controller/API test

Các ca cần database, middleware hoặc controller nằm trong `tests/Feature`: đăng nhập/JWT và refresh token, quản trị người dùng, tạo/phân công ticket và lịch sử, `resolved_at`, bình luận, phạm vi dữ liệu, chatbot và nhập/duyệt Word. PHPUnit cấu hình SQLite `:memory:`; bộ Unit không thay thế kiểm thử PostgreSQL full-text/pgvector, khóa đồng thời hoặc kiểm thử giao diện trình duyệt.

- Request hợp lệ trả đúng status code và schema.
- Validation lỗi trả đúng cấu trúc.
- Request không có token trả `401 Unauthorized`.
- Có token nhưng thiếu quyền trả `403 Forbidden`.
- Tài nguyên không tồn tại trả `404 Not Found`.
- Xung đột dữ liệu trả `409 Conflict` khi phù hợp.
- Kiểm tra danh sách, chi tiết, comments, history và dashboard với ticket ngoài phạm vi. Tổng số bản ghi và timeline của người gửi cũng phải loại ghi chú nội bộ.

### 17.4. Frontend test

Chạy từ `FrontEnd-RJ`:

```powershell
npm test
npm run lint
npm run build
```

Đã triển khai bằng test runner có sẵn của Node.js, không cần cài thêm thư viện:

- `api.test.js`: khôi phục phiên khi F5, refresh đồng thời, logout và phản hồi đến muộn, lỗi mạng, storage bị chặn, lấy nhiều trang và hủy request. `fetch` và `sessionStorage` được giả lập, không gọi backend thật.
- `apiHelpers.test.js`: mã hóa bộ lọc tiếng Việt/ký tự đặc biệt, giữ `0`/`false`, chuẩn hóa lỗi validation và phản hồi không có body.
- `helpdesk.test.js`: quyền employee/technician/admin, tự nhận và mất quyền khi bàn giao, ticket kết thúc chỉ đọc, ID chuỗi/số và chữ viết tắt tên tiếng Việt.
- `commentReadState.test.js`: mốc đã đọc theo tài khoản/ticket, giữ khi F5, ID lớn, phản hồi cũ, storage lỗi và chia sẻ mốc đọc trong bộ nhớ.

Các test này kiểm tra logic JavaScript; kiểm thử React component/DOM, form, điều hướng và end-to-end trên trình duyệt là phần mở rộng tiếp theo.

### 17.5. Kịch bản kiểm thử end-to-end quan trọng

1. Employee đăng nhập và tạo ticket.
2. Admin phân công ticket cho technician.
3. Technician bắt đầu xử lý và yêu cầu thêm thông tin.
4. Employee phản hồi công khai. Theo phương án đề xuất ở mục 24, backend đưa ticket về `IN_PROGRESS` trong cùng transaction với bình luận.
5. Technician hoàn tất giải pháp. Employee xem được kết quả và lịch sử, các thao tác sửa hoặc bình luận tiếp trả `409` trên ticket vừa hoàn tất nếu người dùng vốn có quyền thao tác.
6. Dashboard tăng số ticket hoàn tất và lấy thời gian xử lý từ `createdAt` đến `resolvedAt`.

Kiểm tra thêm nhánh hủy độc lập. Employee hủy ticket của mình ở `ASSIGNED` kèm lý do, trạng thái thành `CANCELLED`, lịch sử giữ được người hủy và lý do. Ticket này được loại khỏi số quá hạn và thời gian xử lý trung bình của ticket hoàn tất.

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
- Kiểm tra bộ migration hiện có trên PostgreSQL trống, sau đó đồng bộ model, relationship, factory và seeder với schema. Kiểm tra tạo được người dùng có phòng ban và ít nhất một vai trò.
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

**Kết quả:** API xử lý được cả hai nhánh kết thúc ở `COMPLETED` hoặc `CANCELLED`.

### Giai đoạn 4 - Frontend React

- Khởi tạo React JavaScript + Vite. **Đã hoàn thành bộ khung ban đầu.**
- Xây dựng layout, route và authentication state.
- Trang đăng nhập và dashboard cơ bản.
- Danh sách, tạo mới và chi tiết ticket.
- Giao diện kỹ thuật viên và quản trị.
- Xử lý lỗi, loading, empty state và responsive.

**Kết quả:** người dùng có thể thực hiện toàn bộ luồng ticket trên giao diện.

### Giai đoạn 5 - Dashboard và báo cáo MVP

- Số liệu theo trạng thái, danh mục và mức ưu tiên sau khi hoàn thiện hợp đồng dashboard ở mục 24.
- Hiệu suất theo kỹ thuật viên.
- Thời gian phản hồi và xử lý trung bình.
- Ticket quá hạn.
- Bộ lọc theo khoảng thời gian.

**Kết quả:** quản trị viên theo dõi được hoạt động hỗ trợ bằng số liệu.

### Giai đoạn 6 - Kiểm thử tích hợp và triển khai MVP

- Bổ sung test cho các luồng quan trọng.
- Rà soát bảo mật và validation.
- Tối ưu truy vấn và tránh N+1 query.
- Docker hóa backend, frontend và PostgreSQL.
- Chuẩn hóa log và health check.
- Chuẩn bị dữ liệu demo, tài liệu API và kịch bản thuyết trình.

**Kết quả:** phiên bản ổn định có thể demo hoặc triển khai.

### Sau MVP

Ưu tiên theo nhu cầu thực tế các chức năng đính kèm tệp, thông báo, email, đánh giá hài lòng và xuất báo cáo ở mục 5.2.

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

Các phương án dưới đây là **đề xuất để nhóm duyệt**, theo thứ tự cần dùng khi triển khai.

Backend hiện áp dụng các phương án đề xuất cho thời hạn access token sau khi đăng xuất, phạm vi kỹ thuật viên, mức `URGENT` và cách ghi nhận phản hồi. Giao diện React dùng các API đã triển khai. Thống kê theo mức ưu tiên thuộc lộ trình ở mục 20.

| Trước khi viết | Quyết định còn mở | Phương án đề xuất cho MVP |
|---|---|---|
| Đăng nhập SPA | Giữ phiên sau khi tải lại trang và hiệu lực của access token sau logout/đổi mật khẩu | Đã giữ cặp token trong `sessionStorage` theo tab và khôi phục qua `/auth/me` hoặc `/auth/refresh`. Đăng xuất xóa token đã lưu ngay khi bắt đầu và gọi API thu hồi refresh token. Access token hết hiệu lực theo TTL như hợp đồng hiện tại. |
| Policy và màn hình phân công | Kỹ thuật viên thấy hàng đợi nào, được chuyển giao và hủy đến đâu? | Cho xem và tự nhận ticket `NEW` chưa có người phụ trách. Chỉ kỹ thuật viên đang phụ trách được chuyển giao ticket đang hoạt động cho kỹ thuật viên khác. Admin điều phối toàn hệ thống. Kỹ thuật viên chỉ được hủy theo quyền người gửi nếu chính họ tạo ticket. Form chuyển giao dùng danh sách người nhận đang hoạt động gồm ID, tên và phòng ban qua `/tickets/{id}/assignees`; `GET /users` vẫn chỉ dành cho admin. |
| Form tạo và xử lý ticket | Người gửi có được tự chọn `URGENT`? | Người gửi chọn tối đa `HIGH`. Admin được nâng lên `URGENT`. Technician không được sửa thông tin ticket, vẫn xử lý qua trạng thái, bình luận và ghi chú. |
| Bình luận và dashboard | Phản hồi nào kết thúc chờ và phản hồi nào bắt đầu được tính vào chỉ số? | Bình luận công khai của người gửi khi đang chờ đưa ticket về `IN_PROGRESS`. Phản hồi công khai đầu tiên của người phụ trách hoặc admin cho người gửi ghi `first_responded_at` một lần. Ghi chú nội bộ và thao tác phân công không tính. |
| Dashboard | Đề xuất dự án yêu cầu thống kê theo mức ưu tiên, nhưng bốn endpoint dashboard hiện chưa trả nhóm số liệu này. | Bổ sung số lượng theo từng mức ưu tiên vào `GET /dashboard/summary`, dùng cùng phạm vi quyền và khoảng thời gian với tổng ticket. |

**Tài liệu cần đồng bộ khi nộp đồ án.** Hình use case còn ghi “Đóng hoặc yêu cầu mở lại ticket” và đề xuất dự án còn bước đóng sau hoàn tất. Khi cập nhật hai tài liệu này, dùng vòng đời ở mục 6 và đặc tả API. [Sơ đồ use case](UseCaseDiagram-ITHelpdesk.png) · [Đề xuất dự án](outputs/PROJECT_PROPOSAL_IT_HELPDESK.docx)

## 25. Kết luận

Bước triển khai đầu tiên là chạy migration trên PostgreSQL trống, hoàn thiện model và seed được một tài khoản có phòng ban và vai trò. Sau đó, kiểm tra đăng nhập và `GET /api/v1/auth/me` với tài khoản này trước khi nối luồng ticket ở mục 17.5.
