# Đối chiếu bảng test case với mã kiểm thử

Mã `TC-*` dùng theo [bảng Excel Bảng kiểm thử IT Helpdesk Management](../outputs/01a21ae2-f963-7fc1-93a9-0e56c81e43c5/Bang_Test_Case_IT_Helpdesk.xlsx), gồm 59 ca. Những ca có nhiều bước có thể dùng chung một bài kiểm thử tích hợp, chẳng hạn một ticket đi qua các bước phân công, xử lý, phản hồi và hoàn tất. Cột **Đối chiếu khi chạy demo** ghi phần cần quan sát trên giao diện thật hoặc GitHub.

Các test API bổ sung nằm trong `tests/Feature`, còn test logic độc lập vẫn nằm trong `tests/Unit`. Test frontend mô phỏng API và storage để kiểm tra logic JavaScript. Việc một mã có test tự động không có nghĩa là mọi thao tác giao diện trong ca đó đã được kiểm thử bằng trình duyệt.

| Mã trong bảng | Kiểm thử tự động | Đối chiếu khi chạy demo |
|---|---|---|
| `TC-AUT-01` | `HelpdeskApiTest::test_tc_aut_01_login_with_username_and_email_returns_the_correct_role` chạy với cả ba vai trò. | Menu, hồ sơ và điều hướng sau đăng nhập. |
| `TC-AUT-02`, `TC-AUT-03` | `HelpdeskApiTest::test_authentication_rotates_tokens_and_revokes_sessions` kiểm tra mật khẩu sai và request chưa xác thực. | Thông báo đăng nhập sai và chuyển về màn hình đăng nhập khi mở URL bảo vệ. |
| `TC-AUT-04` | `api.test.js` mô phỏng reload, truy vấn hồ sơ và khôi phục quyền. | F5 trên cùng một tab trình duyệt. |
| `TC-AUT-05` | `HelpdeskApiTest::test_tc_aut_05_expired_access_token_can_be_refreshed` kiểm tra vòng đời JWT. `api.test.js` kiểm tra các lượt khôi phục đồng thời. | Màn hình mở lại sau khi access token hết hạn. |
| `TC-AUT-06`, `TC-AUT-07` | `HelpdeskApiTest::test_authentication_rotates_tokens_and_revokes_sessions` kiểm tra thu hồi phiên, từ chối mật khẩu cũ và đăng nhập bằng mật khẩu mới. `api.test.js` kiểm tra xóa phiên trình duyệt. | Thao tác Đăng xuất, F5 và đổi mật khẩu qua form. |
| `TC-TKT-01`, `TC-TKT-03`, `TC-TKT-04` | `HelpdeskApiTest::test_ticket_workflow_applies_permissions_and_records_history` kiểm tra tạo, sửa khi còn Mới và phạm vi xem của người gửi. `helpdesk.test.js` kiểm tra quyền hiển thị thao tác. | Form, dữ liệu sau reload và lỗi ở URL chi tiết. |
| `TC-TKT-02` | `HelpdeskApiTest::test_tc_tkt_02_required_ticket_fields_cannot_be_omitted` kiểm tra thiếu tiêu đề, mô tả và danh mục. | Trường bắt buộc và chỉ báo lỗi của form. |
| `TC-TKT-05` | `HelpdeskApiTest::test_tc_tkt_05_filters_sorts_and_paginates_ticket_results` kiểm tra từ khóa, mã ticket, trạng thái, ưu tiên, sắp xếp, trang và kết quả rỗng. | Chuyển trang và đặt lại trang khi đổi bộ lọc. |
| `TC-TKT-06` đến `TC-TKT-12` | `HelpdeskApiTest::test_ticket_workflow_applies_permissions_and_records_history` đi qua ba vai trò, kiểm tra lịch sử phân công, phản hồi, `resolvedAt` và tổng Hoàn tất theo ngày tạo. `helpdesk.test.js` kiểm tra quyền thao tác khi kết thúc. | Chạy DEMO-01 hoặc ticket VPN mới trên ba phiên. Đối chiếu bảng Báo cáo sau hoàn tất. |
| `TC-TKT-13` | `HelpdeskApiTest::test_ticket_workflow_applies_permissions_and_records_history` kiểm tra tự nhận. `helpdesk.test.js` kiểm tra quyền nhận từ hàng đợi. | Hàng đợi và Công việc của tôi sau khi nhận. |
| `TC-TKT-14` đến `TC-TKT-16` | `HelpdeskApiTest::test_technician_handoff_uses_restricted_candidates_and_cannot_edit_ticket_information` kiểm tra danh sách bàn giao, giữ trạng thái đang xử lý, quyền người nhận và từ chối sửa. `helpdesk.test.js` đối chiếu quyền trước và sau bàn giao. | Danh sách thả xuống, nút Chỉnh sửa và địa chỉ form sửa. |
| `TC-TKT-17` đến `TC-TKT-19` | `HelpdeskApiTest::test_tc_tkt_17_tc_tkt_18_tc_tkt_19_guard_cancellation_and_state_transitions` kiểm tra hủy có lý do, chặn hủy khi đang xử lý và chặn hoàn tất bỏ bước. | Hộp thoại hủy và trạng thái chỉ xem sau khi hủy. |
| `TC-TKT-20`, `TC-TKT-21` | Hai bài về vòng đời và bàn giao trong `HelpdeskApiTest` kiểm tra bình luận bị từ chối sau hoàn tất, chỉnh hạn và nâng ưu tiên của admin. | Hiển thị hạn xử lý, nhãn Khẩn và hoạt động tương ứng. |
| `TC-COM-01` đến `TC-COM-04` | `HelpdeskApiTest::test_live_comments_count_only_other_authors_and_visible_messages` và `commentReadState.test.js` kiểm tra phạm vi tin, số chưa đọc, mốc dùng chung và giữ mốc khi tải lại. | Thời điểm badge thay đổi ở danh sách và khi vùng trao đổi hiện trên tab. |
| `TC-COM-05` | Thủ công. | Dùng hai phiên để kiểm tra polling, giữ trang cũ, bản nháp và cuộn về trao đổi mới nhất. |
| `TC-ADM-01`, `TC-ADM-02` | `HelpdeskApiTest::test_tc_adm_01_admin_creates_technician_and_tc_adm_02_rejects_duplicate_accounts` kiểm tra tài khoản mới đăng nhập được và API từ chối username/email trùng. | Hiển thị dữ liệu trên danh sách và cách form báo lỗi. |
| `TC-ADM-03` đến `TC-ADM-05`, `TC-ADM-07` | `HelpdeskApiTest::test_admin_manages_accounts_and_reference_data` kiểm tra khóa và mở tài khoản, giữ admin cuối cùng, sửa phòng ban và quyền quản trị. | Thao tác quản trị trên giao diện và điều hướng theo vai trò. |
| `TC-ADM-06` | `HelpdeskApiTest::test_tc_adm_06_active_category_is_available_and_can_be_used_by_an_employee` kiểm tra danh mục mới có trong API của nhân viên và chọn được khi tạo ticket qua API. | Danh mục xuất hiện trên form React. |
| `TC-RAG-01` đến `TC-RAG-04` | `AssistantTest` kiểm tra nguồn VPN 809, hỏi lại hệ điều hành và chuyển hỗ trợ khi thiếu nguồn. `KnowledgeDocumentTest::test_uploaded_manual_answers_the_right_section_without_mixing_other_topics` kiểm tra VPN chung và loại mục không liên quan. | Nội dung hội thoại và thao tác mở nguồn trên trình duyệt. |
| `TC-RAG-05`, `TC-RAG-08` | `AssistantTest::test_tc_rag_05_tc_rag_08_redacted_draft_only_creates_a_ticket_after_submission` kiểm tra ẩn dữ liệu mẫu, chỉ tạo sau khi gọi API gửi và lưu mô tả đã sửa. | Nút chuyển câu hỏi và dữ liệu nạp vào form. |
| `TC-RAG-06`, `TC-RAG-07` | `AssistantTest`, `KnowledgeDocumentTest` và `helpdesk.test.js` kiểm tra quyền hỏi, tạo yêu cầu và lấy nguồn nội bộ. | Menu bị ẩn, địa chỉ trực tiếp và màn hình xem nguồn. |
| `TC-DOC-01` đến `TC-DOC-05` | `KnowledgeDocumentTest` kiểm tra trích xuất Word và tạo nháp, quyền mặc định, duyệt và tra cứu, phân quyền upload, sai định dạng và vượt giới hạn. | Bộ chọn tệp, xem trước và thông báo của form. |
| `TC-DOC-06` | `KnowledgeDocumentTest::test_tc_doc_06_second_admin_cannot_overwrite_a_newer_draft_revision` kiểm tra hai admin và phản hồi `409 DOCUMENT_CHANGED`. | Thông báo xung đột và thao tác tải lại bản nháp trên giao diện. |
| `TC-UI-01`, `TC-UI-03` | Thủ công. | Thử các kích thước màn hình và kiểm tra chi tiết ticket khi tải thành công. |
| `TC-UI-02` | `api.test.js` kiểm tra một lần mất mạng tạm thời khi khôi phục phiên và thử lại. | Bật Offline trong DevTools khi đang dùng danh sách, rồi quan sát hiển thị và thử tải lại. |
| `TC-API-01` | `SwaggerTest` kiểm tra tài nguyên UI, Bearer và các route OpenAPI. `HelpdeskApiTest` kiểm tra đăng nhập và `/auth/me`. | Dùng nút Authorize trên Swagger UI. |
| `TC-CI-01` | Kiểm tra kết quả trực tiếp trên GitHub Actions. | Mở lượt push mới của `quangdh`, đối chiếu ba job CI, tải artifact còn hạn và xem job Deploy staging khi CI đạt. Đối chiếu commit trong Summary với `/release.json` của frontend. |

Ca `TC-CI-01` trong Excel được viết khi workflow có hai job. Pipeline hiện có ba job CI và một job CD, nên dùng tiêu chí cập nhật ở bảng này khi kiểm tra. Lượt PR chỉ chạy CI, job CD được bỏ qua. Xem [cấu hình CI/CD](CI_CD.md).

Từ thư mục `BackEnd-LV`, chạy `composer test:feature` để kiểm tra các luồng API bằng SQLite trong bộ nhớ. `composer test` chạy cả Unit và Feature. Từ `FrontEnd-RJ`, chạy `npm test` hoặc `npm run test:ci` để lấy báo cáo JUnit. Nhập kết quả demo vào Excel sau khi quan sát từng ca trên hệ thống thật.
