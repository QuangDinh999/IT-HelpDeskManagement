# Trợ lý IT sử dụng RAG

**Đặc tả chức năng và thiết kế đề xuất cho IT Helpdesk Management System**

Trợ lý IT giúp người dùng trả lời hai câu hỏi trước khi gửi ticket: “Tôi có thể tự xử lý sự cố này theo hướng dẫn nào?” và “Nếu cần kỹ thuật viên, tôi nên cung cấp thông tin gì?”. Người dùng có thể mở bài viết gốc để kiểm tra từng bước hoặc chuyển mô tả sự cố sang biểu mẫu hỗ trợ.

RAG (*Retrieval-Augmented Generation*) là cách tạo câu trả lời dựa trên tài liệu mà hệ thống tìm được cho từng câu hỏi. Với Helpdesk, điều này cho phép đội IT cập nhật quy trình bằng cách sửa và duyệt bài hướng dẫn. Kho tri thức, chức năng truy xuất và giao diện hội thoại đã được tích hợp vào React, Laravel và PostgreSQL của dự án. Mục 8 hướng dẫn cấu hình chế độ tra cứu và nhánh API mô hình. [Phạm vi dự án](../README.md) · [Đặc tả API hiện tại](API_SPECIFICATION.md)

## 1. Trải nghiệm người dùng

Sau khi đăng nhập, nhân viên hoặc admin mở **Trợ lý IT**, nhập câu hỏi bằng tiếng Việt và có thể giữ nguyên tên phần mềm hoặc mã lỗi tiếng Anh. Nút **Tạo yêu cầu hỗ trợ** luôn có sẵn cho các vai trò này, kể cả khi dịch vụ mô hình gặp sự cố. Technician không có chatbot hoặc chức năng tạo ticket; URL trực tiếp và API tương ứng đều bị chặn.

| Tình huống | Cách trợ lý phản hồi | Bước tiếp theo của người dùng |
|---|---|---|
| Có hướng dẫn phù hợp với thiết bị và triệu chứng | Trả lời bằng các bước ngắn. Gắn nguồn ngay sau bước hoặc nhóm bước mà bài viết hỗ trợ. | Mở đúng mục trong bài viết và thử hướng dẫn. |
| Thiếu một chi tiết có thể thay đổi cách xử lý | Hỏi một câu cụ thể, chẳng hạn “Bạn đang dùng Windows hay macOS?”. | Bổ sung chi tiết để tìm lại hoặc chuyển sang tạo ticket. |
| Kho tri thức thiếu hướng dẫn, có hai nguồn mâu thuẫn hoặc người dùng báo đã thử mà vẫn lỗi | Nêu phần còn thiếu và đề xuất bản nháp ticket gồm triệu chứng, mã lỗi và những bước người dùng xác nhận đã thử. | Sửa bản nháp, chọn danh mục, kiểm tra mức ưu tiên rồi nhấn **Gửi yêu cầu**. |

**Ví dụ xuyên suốt – sự cố VPN.** Nhân viên nhập “Ở nhà mình vào VPN công ty không được, báo 809”. Nếu kho có hướng dẫn riêng cho Windows và macOS, trợ lý hỏi hệ điều hành. Khi người dùng trả lời “Windows 11”, trợ lý tìm lại bằng cả triệu chứng ban đầu, mã `809` và hệ điều hành. Nếu bài dành cho Windows chỉ mô tả mã lỗi khác, trợ lý đề nghị chuyển IT. Bản nháp có thể ghi *“Không kết nối được VPN công ty từ nhà trên Windows 11. Ứng dụng báo lỗi 809.”* Đây là ví dụ về hành vi mong đợi. Nội dung khắc phục thực tế do đội IT duyệt trước khi xuất bản.

### Quyền của ba vai trò

| Vai trò | Phạm vi ở phiên bản đầu |
|---|---|
| Nhân viên (`EMPLOYEE`) | Hỏi đáp từ các bài dành cho toàn bộ người dùng đã đăng nhập. Có thể tự gửi ticket qua biểu mẫu. |
| Kỹ thuật viên (`TECHNICIAN`) | Không sử dụng chatbot, không mở nguồn chatbot và không tạo ticket. Tập trung tự nhận, bàn giao, đổi trạng thái, bình luận và ghi chú trên ticket theo phân công. |
| Quản trị viên (`ADMIN`) | Tra cứu cả hai nhóm bài, tải Word, sửa bản nháp, duyệt nội dung và quyết định đối tượng đọc. Dữ liệu có thời điểm thu hồi để loại bài hết hiệu lực khỏi truy xuất. |

Quyền đọc bài và quyền thao tác ticket là hai quyền riêng. Phân công, ghi chú nội bộ, thay đổi trạng thái và hoàn tất ticket vẫn do người có quyền thực hiện trên màn hình nghiệp vụ. Tài khoản TECHNICIAN kèm EMPLOYEE vẫn không được dùng chatbot/tạo ticket; tài khoản có ADMIN được ưu tiên quyền quản trị. API hỏi đáp và đọc nguồn kiểm tra quyền này trước khi gọi mô hình hoặc truy xuất tài liệu, trả 403 khi bị từ chối.

## 2. Kho tri thức và vòng đời bài viết

Bắt đầu với **10–20 bài** thuộc năm nhóm thường gặp trong dự án: VPN, Wi-Fi, Outlook/email, máy in và tài khoản. Đội IT chọn mỗi bài theo một vấn đề cụ thể mà người dùng có thể nhận biết. Chẳng hạn, bài “Không nhận được mã xác thực” cần nêu rõ khi nào người dùng phải liên hệ kỹ thuật viên.

Mỗi bài có mã ổn định, tiêu đề, đối tượng đọc, thiết bị hoặc phiên bản áp dụng, từ khóa và mã lỗi. Phần nội dung nêu triệu chứng, các bước kiểm tra theo thứ tự, kết quả mong đợi và điều kiện chuyển IT. Mỗi phiên bản ghi người duyệt và ngày duyệt. Admin nhập Word, xem trước và duyệt qua giao diện ở mục 9. Các bài mẫu ban đầu được nạp từ Markdown bằng seeder của Laravel.

| Dữ liệu đề xuất | Nội dung cần lưu |
|---|---|
| `knowledge_articles` | Mã bài, phạm vi đọc (`ALL_AUTHENTICATED` hoặc `SUPPORT_ONLY`), phiên bản đang công bố và thời điểm thu hồi. |
| `knowledge_article_versions` | Bài gốc, số phiên bản, tiêu đề, nội dung, từ khóa, người duyệt, thời điểm duyệt và trạng thái lập chỉ mục. |
| `knowledge_chunks` | Phiên bản bài, mục, thứ tự đoạn, văn bản, vector biểu diễn nội dung và định danh mô hình embedding. |

Sau khi bản duyệt được lưu thành công, Laravel đưa tác vụ lập chỉ mục vào hàng đợi. Worker tách bài theo đề mục, giữ các bước phụ thuộc nhau trong cùng một đoạn và tạo *embedding* (vector biểu diễn ý nghĩa) cho từng đoạn. Chỉ chuyển phiên bản đang công bố sau khi mọi đoạn của bản mới đã sẵn sàng. Tác vụ chạy lại phải cho cùng kết quả, không nhân đôi đoạn. Khi thu hồi bài hoặc thu hẹp đối tượng đọc, bộ lọc truy xuất và màn hình xem nguồn áp dụng thay đổi ngay, kể cả khi hàng đợi đang dừng. [Cấu hình hàng đợi Laravel của dự án](../BackEnd-LV/config/queue.php)

Ticket lịch sử, bình luận, ghi chú nội bộ và hội thoại chatbot nằm ngoài tập dữ liệu lập chỉ mục của phiên bản đầu. Nếu muốn tái sử dụng một ca đã giải quyết, kỹ thuật viên viết bài tổng quát từ ca đó, bỏ tên người dùng, thông tin liên hệ và thông tin riêng của máy trước khi gửi duyệt.

## 3. Từ câu hỏi đến câu trả lời có nguồn

```mermaid
flowchart LR
    UI["Trợ lý IT trong React"] --> API["Laravel xác thực JWT"]
    API --> Search["Lọc bài theo quyền và tìm đoạn liên quan"]
    KB[("PostgreSQL và pgvector")] --> Search
    Search --> Check{"Đủ căn cứ?"}
    Check -->|Có| Model["Mô hình soạn câu trả lời từ các đoạn đã chọn"]
    Model --> Verify["Laravel kiểm tra tham chiếu nguồn"]
    Verify --> UI
    Check -->|Thiếu| Next["Hỏi thêm hoặc đề nghị tạo ticket"]
    Next --> UI
```

1. **Xác định phạm vi.** Laravel lấy người dùng và các vai trò hiện hành từ phiên JWT. Cả truy vấn từ khóa và truy vấn vector đều giới hạn ở phiên bản đã công bố, còn hiệu lực và người dùng được phép đọc. Chỉ đưa các đoạn trong phạm vi đó vào ngữ cảnh của mô hình.
2. **Tìm theo từ khóa và ý nghĩa.** Tra chính xác tên sản phẩm và mã như `VPN 809`. Đồng thời dùng embedding để tìm được cùng một triệu chứng khi người dùng viết “không vào được mạng công ty” hoặc “không kết nối được VPN”. PostgreSQL quản lý bài và quyền đọc, còn extension pgvector hỗ trợ tìm vector gần nhau. Cần kiểm tra extension trên PostgreSQL đích trước khi chọn cấu hình triển khai. [Tài liệu pgvector](https://github.com/pgvector/pgvector#hybrid-search)
3. **Chọn bằng chứng.** Hợp nhất hai danh sách theo thứ hạng, bỏ các đoạn trùng nhau và đối chiếu thiết bị, phiên bản, mã lỗi. Lấy tối đa năm đoạn làm điểm khởi đầu thử nghiệm. Hiệu chỉnh tiêu chí “đủ căn cứ” bằng câu hỏi có đáp án mẫu. Một bài cùng chủ đề nhưng khác mã lỗi chưa đủ để hướng dẫn xử lý.
4. **Soạn và kiểm tra.** Mô hình nhận câu hỏi đã lược thông tin nhạy cảm, nội dung các đoạn và mã tham chiếu do backend cấp. Laravel đối chiếu từng mã tham chiếu với tập đoạn vừa tìm được, kiểm tra lại hiệu lực và lấy tiêu đề, trích đoạn trực tiếp từ kho. Nếu tham chiếu sai, chuyển sang nhánh thiếu căn cứ. Một mã hợp lệ xác nhận được đoạn trích tồn tại. Khi nghiệm thu, kỹ thuật viên còn phải kiểm tra nội dung đoạn có thực sự hỗ trợ bước hướng dẫn hay không.

## 4. Tích hợp React và Laravel

Các đường dẫn API dưới đây dùng tiền tố `/api/v1`. Hai endpoint đầu là API chatbot được bổ sung.

| Endpoint | Mục đích |
|---|---|
| `POST /assistant/answers` | Nhận `question` và `clarification` tùy chọn. Trả `200` cho cả ba kết quả nghiệp vụ: `answered`, `needs_clarification`, `handoff`. |
| `GET /knowledge/articles/{id}?version=2` | Mở phiên bản được trích dẫn sau khi kiểm tra lại quyền. Nếu bài đã thu hồi, bị thay thế hoặc nằm ngoài phạm vi, trả `404` và mời tìm lại hướng dẫn hiện hành. |
| `GET /categories?isActive=true` và `POST /tickets` | Biểu mẫu hiện tại tải danh mục và chỉ gửi ticket sau khi người dùng xác nhận. Backend lấy người tạo từ JWT và đặt trạng thái ban đầu là `NEW`. |

**Ví dụ phản hồi minh họa của endpoint hỏi đáp.** Số bài, phiên bản và trích đoạn dưới đây là dữ liệu mẫu cho hợp đồng API.

```json
{
  "data": {
    "outcome": "answered",
    "parts": [
      {
        "text": "Ghi lại mã lỗi hiển thị trong ứng dụng VPN để cung cấp cho bộ phận IT.",
        "sourceIds": ["s1"]
      }
    ],
    "sources": [
      {
        "id": "s1",
        "articleId": 12,
        "version": 2,
        "sectionId": "thong-tin-can-ghi",
        "title": "VPN trên Windows",
        "excerpt": "Khi liên hệ IT, cung cấp mã lỗi mà ứng dụng VPN hiển thị."
      }
    ],
    "ticketDraft": {
      "title": "VPN báo lỗi 809 trên Windows 11",
      "description": "VPN báo lỗi 809 trên Windows 11"
    },
    "mode": "openai"
  }
}
```

Ở nhánh `needs_clarification`, `parts` chứa câu hỏi làm rõ. React giữ câu hỏi ban đầu trong bộ nhớ của tab và gửi lại cùng câu trả lời bổ sung qua `clarification`. Nếu vẫn thiếu căn cứ sau lượt bổ sung, trả `handoff` với `ticketDraft` gồm `title` và `description`. Nguồn và mã trích dẫn có thể để trống khi trợ lý chỉ hỏi thêm hoặc tóm tắt lời người dùng.

Khi người dùng chọn **Tạo yêu cầu hỗ trợ**, React chuyển bản nháp trong bộ nhớ tới `#/tickets/new`. Bổ sung đầu vào điền sẵn cho `TicketForm`. Người dùng có thể sửa tiêu đề, mô tả, chọn danh mục và kiểm tra mức ưu tiên trước khi gửi. Nếu mở biểu mẫu từ một câu trả lời hoặc trong lúc dịch vụ lỗi, dùng thông tin sự cố người dùng đã nhập. Không đưa toàn bộ hội thoại vào ticket hoặc lên URL. [Biểu mẫu tạo ticket](../FrontEnd-RJ/src/TicketForm.jsx) · [Định tuyến React](../FrontEnd-RJ/src/App.jsx) · [Route Laravel](../BackEnd-LV/routes/api.php)

Giao diện hiển thị rõ trạng thái đang tìm, câu trả lời, nguồn có thể mở và lỗi tạm thời. `422` báo đầu vào cần sửa, `429` yêu cầu chờ trước khi hỏi lại, `503` cho biết dịch vụ chưa sẵn sàng. Khi gặp lỗi tạm thời, giữ câu hỏi trong tab và cho phép thử lại hoặc mở biểu mẫu. Nhánh thiếu tài liệu vẫn trả kết quả nghiệp vụ thành công để người dùng biết vì sao trợ lý đề nghị chuyển IT.

## 5. Dữ liệu và vận hành

- **Dữ liệu gửi mô hình.** Màn hình nhắc người dùng bỏ mật khẩu, OTP và token. Laravel giới hạn độ dài câu hỏi và lọc các mẫu nhạy cảm trước cả bước tạo embedding lẫn bước sinh câu trả lời. Lưu khóa nhà cung cấp ở backend. Việc dùng dịch vụ bên ngoài phụ thuộc vào chính sách xử lý và lưu dữ liệu nội bộ.
- **Giới hạn tác động.** Nội dung bài viết là dữ liệu tham khảo. Mô hình chỉ được trả văn bản và mã tham chiếu đã cấp. Laravel kiểm tra quyền, quyết định hành động mà giao diện được hiển thị và không cấp công cụ sửa ticket cho mô hình. [Hướng dẫn OWASP về phân quyền và xác minh nguồn trong RAG](https://genai.owasp.org/llmrisk/llm082025-vector-and-embedding-weaknesses/)
- **Hội thoại và quan sát hệ thống.** Đề xuất chỉ giữ nội dung hội thoại trong bộ nhớ của tab ở phiên bản đầu và xóa khi đăng xuất hoặc đổi tài khoản. Backend ghi mã yêu cầu, loại kết quả, mã phiên bản bài, độ trễ, lỗi dịch vụ và lượng token. Tránh ghi câu hỏi nguyên văn, nội dung ticket, bí mật và JWT vào log.
- **Chi phí.** Chỉ tạo lại embedding cho nội dung thay đổi hoặc khi đổi mô hình. Giới hạn số đoạn, độ dài đầu ra và số lượt theo người dùng. Theo dõi chi phí trung bình mỗi lượt cùng thời gian phản hồi ở phân vị 95 để so sánh phương án chạy nội bộ với dịch vụ thuê ngoài.

## 6. Kiểm thử và tiêu chí nghiệm thu

Chuẩn bị **30 câu tiếng Việt** kèm vai trò, kết quả mong đợi và bài hoặc mục đúng khi có. Đề xuất 12 câu diễn đạt bằng nhiều cách, 6 câu có mã lỗi gần giống nhau, 6 câu cần hỏi thêm và 6 câu ngoài kho. Dùng ví dụ riêng để chỉnh tham số. Giữ 30 câu này cho lần đánh giá nghiệm thu và chạy lại khi thay mô hình hoặc thay cách chia đoạn.

| Phép kiểm | Mốc nghiệm thu đề xuất cho bản thử nghiệm |
|---|---|
| Tìm đúng nguồn | Ít nhất 16/18 câu có đáp án trực tiếp tìm thấy mục đúng trong năm đoạn đầu. |
| Trả lời có căn cứ | Kỹ thuật viên mở từng trích dẫn và đối chiếu từng bước. Mọi bước hướng dẫn được hiển thị đều phải có nguồn thực sự hỗ trợ và đúng điều kiện áp dụng. |
| Nhận biết giới hạn | Cả 6 câu thiếu chi tiết dẫn tới câu hỏi làm rõ. Cả 6 câu ngoài kho dẫn tới đề nghị chuyển IT, không sinh cách khắc phục suy đoán. |
| Phân quyền và thu hồi | Thử cùng câu hỏi và cùng URL nguồn bằng ba vai trò. Technician nhận 403 khi hỏi chatbot hoặc mở nguồn. Nhân viên không nhận tiêu đề, trích đoạn hay nội dung bài nội bộ. Bài vừa thu hồi biến mất ở lần tra cứu kế tiếp và đường dẫn cũ không mở được. |
| Chuyển sang ticket | Bấm mở rồi hủy bản nháp tạo 0 ticket. Khi xác nhận một lần, hệ thống tạo đúng 1 ticket `NEW`, đúng người gửi và đúng nội dung đã chỉnh. Mô phỏng dịch vụ mô hình ngừng phản hồi để kiểm tra người dùng vẫn gửi được yêu cầu. |

**Kịch bản demo ba tài khoản.** Nhân viên hỏi về VPN 809 và gửi một ticket mới khi cần IT can thiệp. Quản trị viên tra cứu bài nội bộ và phân công ticket trên giao diện hiện có. Kỹ thuật viên xử lý rồi hoàn tất ticket theo luồng nghiệp vụ, không có chatbot hoặc nút tạo yêu cầu. Cuối cùng đăng nhập lại bằng tài khoản nhân viên để xác nhận thấy kết quả xử lý và không mở được nguồn nội bộ. Dùng ticket mới để có thể lặp lại kịch bản.

## 7. Trình tự phát triển

| Giai đoạn | Công việc | Điều kiện chuyển bước |
|---|---|---|
| 1. Chuẩn bị tri thức | Chọn người duyệt, soạn 10–20 bài, gắn đối tượng đọc, lập bộ câu hỏi và kiểm tra pgvector trên PostgreSQL đích. | Đội IT xác nhận nội dung, phạm vi đọc và đáp án tham chiếu. |
| 2. Thử nghiệm truy xuất | Nhập bài, lập chỉ mục qua queue, so sánh tìm từ khóa với tìm kết hợp trên tiếng Việt. | Đạt mốc tìm đúng nguồn và vượt qua phép thử phân quyền, cập nhật, thu hồi. |
| 3. Nối mô hình và giao diện | Thêm hai API, màn hình Trợ lý IT, liên kết đến mục nguồn và chuyển bản nháp sang biểu mẫu. | Chạy đạt các phép thử về dẫn nguồn, hỏi thêm, chuyển IT và lỗi dịch vụ. |
| 4. Chạy thử với người dùng | Chạy demo ba vai trò, đo độ trễ, chi phí và xem các chủ đề thường phải chuyển IT. | Đội IT duyệt kết quả và chọn những khoảng trống cần viết thêm bài. |

Trước khi tích hợp mô hình, nhóm dự án cần chốt nơi được phép xử lý dữ liệu, ngân sách mỗi tháng và người chịu trách nhiệm duyệt bài. Chọn mô hình embedding theo độ chính xác truy xuất tiếng Việt và mã lỗi. Chọn mô hình sinh câu trả lời theo độ bám nguồn, độ trễ và chi phí trên cùng bộ câu hỏi. Các mốc ở mục 6 là tiêu chí đề xuất, chưa phải kết quả đo của hệ thống.

## 8. Sử dụng bản đã triển khai

Mở React, đăng nhập bằng tài khoản nhân viên hoặc admin và chọn **Trợ lý IT**. Sáu bài mẫu nằm trong `BackEnd-LV/resources/knowledge`, gồm VPN 809 trên Windows, Wi-Fi, Outlook, máy in, tài khoản và một quy trình VPN nội bộ chỉ admin được đọc qua chatbot. Nội dung được đánh dấu là mẫu để đội IT rà soát trước khi áp dụng cho doanh nghiệp.

Từ thư mục `BackEnd-LV`, chuẩn bị database bằng các lệnh dưới đây. Cấu hình PostgreSQL phải có extension `vector`. Seeder chạy lại sẽ giữ các bài và phiên bản đã tồn tại.

```powershell
php artisan migrate
php artisan db:seed --class=KnowledgeDemoSeeder
php artisan rag:index --sync
```

Hai chế độ được cấu hình qua `.env` của backend.

| Chế độ | Hành vi |
|---|---|
| `RAG_MODE=search` | Tìm từ khóa và trích nguyên văn từ kho. Dùng được khi chưa có API key. Các đoạn có `embedding=null`, `embedding_model=lexical-v1`. Giao diện ghi rõ chế độ tra cứu. |
| `RAG_MODE=openai` | Tạo embedding, kết hợp vector và từ khóa, gọi mô hình để soạn trả lời có nguồn. Cần `OPENAI_API_KEY`. |

Tìm kiếm ưu tiên đề mục, từ khóa và câu hỏi thường gặp của từng đoạn, giảm trọng số các từ chung như “kết nối” và “công ty”. Các đoạn chỉ có tiêu đề được bỏ qua. Một câu hỏi VPN thông thường không tự dùng bài dành riêng cho mã lỗi 809 khi người dùng chưa nêu mã đó. Nếu nguồn chỉ khớp các từ chung, trợ lý chuyển sang hỗ trợ thay vì trả một bài bất kỳ.

Ở chế độ `search`, câu trả lời trích tối đa hai đoạn cùng bài và cùng đề mục phù hợp nhất, bỏ các dòng siêu dữ liệu “Từ khóa” và “Câu hỏi thường gặp” khỏi phần trả lời; nguồn mở ra vẫn giữ nguyên văn. Không ghép hai mục VPN, Wi-Fi hoặc Outlook vào cùng câu trả lời chỉ vì có từ trùng nhau. Cách xếp hạng này áp dụng ngay trên chỉ mục đang có, không yêu cầu tải lại tài liệu hoặc bật OpenAI.

Để bật nhánh API, tự đặt các giá trị dưới đây trong `.env` local, sau đó chạy `php artisan config:clear` và `php artisan rag:index --sync`. Khi đổi mô hình, lệnh tạo phiên bản lập chỉ mục mới, giữ nguồn đang công bố cho đến khi bản mới hoàn tất. Các bài được xử lý độc lập. Trong lúc chuyển đổi, bài chưa có vector mới vẫn có thể được tìm theo từ khóa.

```dotenv
RAG_MODE=openai
OPENAI_API_KEY=your_local_api_key
RAG_EMBEDDING_MODEL=text-embedding-3-small
RAG_ANSWER_MODEL=gpt-6-luna
```

Gateway dùng Embeddings API với 1.536 chiều và Chat Completions với Structured Outputs, `reasoning_effort=none`. Khi thay mô hình sinh câu trả lời, chọn mô hình hỗ trợ các tham số này. Key được đọc bởi Laravel. Chế độ `openai` báo `503` khi thiếu key hoặc dịch vụ lỗi, đồng thời giao diện vẫn cho chuyển câu hỏi sang biểu mẫu ticket.

Để lập chỉ mục qua queue, chạy `php artisan rag:index` rồi chạy worker `php artisan queue:work --tries=3 --timeout=60`. Sau khi đổi cấu hình, khởi động lại worker. Bản local mặc định giữ hội thoại trong bộ nhớ tab. Khi chuyển từ chatbot sang ticket, backend trả bản nháp cho mọi kết quả để người dùng có thể chuyển IT bất kỳ lúc nào. Mô tả dùng câu hỏi và thông tin bổ sung đã lược mẫu bí mật, người dùng có thể bổ sung các bước đã thử trước khi gửi.

Thử các câu “VPN báo lỗi 809 trên Windows 11”, “Wi-Fi kết nối nhưng không vào được Internet”, “Outlook không nhận được thư mới” và “VPN báo lỗi 999”. Mở nguồn để đối chiếu bài, thử bằng ba vai trò, rồi chọn **Chuyển sang tạo ticket**. Nhánh `openai` được kiểm thử tự động bằng phản hồi HTTP mô phỏng. Việc đo chất lượng trả lời của mô hình thật cần API key và bộ câu hỏi ở mục 6.

## 9. Tải Word, xem trước và duyệt

Admin mở **Kho tri thức RAG** tại `#/knowledge`, chọn file `.docx` tối đa 10 MB rồi chọn **Tải lên và xem trước**. Laravel đọc văn bản chính, đề mục, các mục danh sách và bảng theo thứ tự, tạo bài với phiên bản `DRAFT`. Quyền đọc ban đầu là `SUPPORT_ONLY`. Bản nháp được lưu trong database để admin có thể quay lại duyệt sau.

Admin xem nội dung trích xuất và các thông báo đối chiếu. Có thể chuyển sang **Chỉnh sửa nội dung** để bổ sung hoặc sửa, đặt tiêu đề, từ khóa, hệ điều hành, danh mục và đối tượng đọc. Chọn **Lưu bản nháp**, kiểm tra lại rồi chọn **Duyệt và đưa vào RAG**. Mỗi thao tác lưu/duyệt gửi `revision` của bản xem trước. Nếu admin khác đã thay đổi tài liệu, backend trả `409` để yêu cầu tải lại bản hiện hành.

Phạm vi mặc định khi tải Word là **Chỉ quản trị viên** (`SUPPORT_ONLY`). Để nhân viên hỏi dựa trên tài liệu, chọn **Nhân viên và quản trị viên** (`ALL_AUTHENTICATED`) rồi lưu trước khi duyệt. Tài liệu đã duyệt bị khóa cả nội dung và phạm vi ở giao diện hiện tại; nếu cần công bố cho đối tượng khác, tải lại thành bản nháp mới, chọn đúng phạm vi rồi duyệt. Tìm kiếm không tự mở quyền đọc của tài liệu.

Sau khi duyệt, hệ thống ghi người duyệt và thời điểm, khóa nội dung của phiên bản rồi chạy `IndexKnowledgeVersion`. Chế độ `search` lập chỉ mục ngay trong request. Chế độ `openai` đưa tác vụ vào queue, cần worker ở mục 8 đang chạy. Giao diện cập nhật trạng thái định kỳ khi đang chờ. Chỉ sau khi mọi đoạn đã sẵn sàng, worker mới chuyển `published_version_id`, cho phép chatbot tìm và trích dẫn bài theo quyền đọc.

Nếu tác vụ lỗi, giao diện hiển thị trạng thái và nút **Thử lại lập chỉ mục**. Chạy lại dùng cùng phiên bản và khóa xử lý hiện có. Các bài chưa lập chỉ mục thành công tiếp tục nằm ngoài phạm vi truy xuất. Phiên bản đã công bố được giữ ổn định khi tác vụ cũ hoặc thao tác duyệt được thử lại.

| API dành riêng cho admin | Mục đích |
|---|---|
| `GET /api/v1/admin/knowledge/documents` | Danh sách phiên bản mới nhất, phân trang từ 0. |
| `POST /api/v1/admin/knowledge/documents` | Multipart gồm `file` và `importKey` dạng UUID. Trả nội dung nháp, cảnh báo và `revision`. Gửi lại cùng key/file nhận lại cùng bài. |
| `GET /api/v1/admin/knowledge/documents/{id}` | Đọc bản xem trước và trạng thái theo ID bài. |
| `PATCH /api/v1/admin/knowledge/documents/{id}/draft` | Lưu tiêu đề, nội dung, quyền đọc, danh mục, từ khóa và hệ điều hành của bản nháp. |
| `POST /api/v1/admin/knowledge/documents/{id}/approve` | Duyệt hoặc thử lại lập chỉ mục với `revision` hiện hành. |

Mọi endpoint quản lý yêu cầu JWT, tài khoản hoạt động và vai trò `ADMIN`. Nhân viên/kỹ thuật viên nhận `403` khi gọi các endpoint này, còn quyền đọc bài đã công bố tiếp tục tuân theo `ALL_AUTHENTICATED` hoặc `SUPPORT_ONLY`. Migration `2026_12_13_000002_add_docx_import_metadata.php` bổ sung `source_filename`, `source_sha256`, `import_key` và `import_warnings` vào bảng phiên bản. Database lưu nội dung trích xuất, tên và checksum nguồn để đối chiếu.

Bản xem trước hiển thị văn bản để duyệt. Định dạng trang Word được chuyển thành các đề mục và đoạn. Với bảng, nội dung các ô được giữ theo từng hàng. Số thứ tự tự động của danh sách được hiển thị thành gạch đầu dòng. Admin cần đối chiếu các bước có tham chiếu số thứ tự. Ảnh, sơ đồ, textbox, chú thích, đầu/chân trang và tài liệu chỉ có ảnh cần được chuyển thành văn bản hoặc bổ sung thủ công trước khi duyệt. Chức năng hiện tại hỗ trợ phần văn bản và bảng, cùng thông báo cho các thành phần cần rà soát.

Máy chủ cần PHP `zip` và `dom`, cùng giới hạn PHP/web server đủ cho file 10 MB. Bộ đọc giới hạn số entry ZIP, kích thước sau giải nén và XML, từ chối macro/DOCTYPE, đồng thời đọc nội dung trực tiếp trong ZIP mà không giải nén file ra đường dẫn người dùng cung cấp. Nội dung tối đa 100.000 ký tự và 64 đoạn cho mỗi lần lập chỉ mục.
