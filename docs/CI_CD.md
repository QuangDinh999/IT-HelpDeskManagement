# CI cho nhánh quangdh

Workflow: [`.github/workflows/ci.yml`](../.github/workflows/ci.yml).

Bản hiện tại chạy kiểm tra mã nguồn, build và chuẩn bị triển khai demo theo [hướng dẫn Vercel, Render và Supabase](DEPLOY_STAGING.md). Job deploy chỉ kích hoạt trên push của `quangdh` khi biến repository `STAGING_DEPLOY_ENABLED=true`.

## Khi nào workflow chạy?

- Push commit lên `quangdh`.
- Tạo, mở lại hoặc cập nhật Pull Request có **nhánh đích là `quangdh`**.
- Có khai báo `workflow_dispatch` để hỗ trợ chạy thủ công. GitHub chỉ hỗ trợ trigger này khi workflow đã có trên nhánh mặc định. Khi file chỉ nằm trên `quangdh`, hãy dùng push/PR để kích hoạt; nút **Run workflow** có thể chưa xuất hiện. [GitHub: chạy workflow thủ công](https://docs.github.com/en/actions/how-tos/manage-workflow-runs/manually-run-a-workflow)

Push lên `main` và PR có nhánh đích `main` không thuộc trigger hiện tại. Có thể mở rộng danh sách nhánh sau khi thống nhất quy trình merge.

Lượt PR cũ bị hủy khi có commit mới. Các lượt push cùng nhánh được xếp hàng để deploy đang chạy có thể hoàn tất. Các job PHPUnit, React và image Laravel chạy song song trên `ubuntu-24.04`. Workflow yêu cầu `contents: read` và checkout không giữ credential trong Git config.

## Job backend

Tên check: **Backend / PHPUnit**.

1. Checkout đúng phiên bản của sự kiện; với PR, GitHub mặc định kiểm tra bản merge thử.
2. Chuẩn bị PHP 8.2, Composer 2 và các extension cần thiết, gồm SQLite, mbstring, DOM, XML, ZIP.
3. Chạy `composer validate --strict` để kiểm tra manifest và lockfile.
4. Khôi phục cache các gói Composer đã tải, sau đó `composer install --no-interaction --prefer-dist --no-progress`.
5. Sao chép `.env.example` trên runner, tạo `APP_KEY` riêng cho lượt chạy và xóa config cache.
6. Chạy PHPUnit suite `Unit`, lưu `build/test-results/unit.xml`.
7. Chạy suite `Feature`, lưu `build/test-results/feature.xml`. Nếu Unit lỗi nhưng môi trường đã chuẩn bị thành công, Feature vẫn được chạy để có kết quả đầy đủ; job vẫn báo lỗi.
8. Upload các báo cáo XML đã tạo, kể cả khi test thất bại. Lượt chạy bị hủy không tiếp tục upload.

Các biến môi trường của job ép dùng `APP_ENV=testing`, SQLite `:memory:`, cache/session dạng array, queue đồng bộ và `RAG_MODE=search`. Không cần GitHub Secret, database cá nhân hoặc khóa OpenAI thật. Các test OpenAI dùng HTTP giả lập.

Bộ hiện tại gồm 150 Unit và 19 Feature. Số lượng thay đổi theo các test bổ sung sau này; workflow không khóa số ca test.

## Job frontend

Tên check: **Frontend / lint, tests and build**.

1. Checkout mã nguồn.
2. Cài Node theo [`FrontEnd-RJ/.node-version`](../FrontEnd-RJ/.node-version), hiện là `24.14.0`; cache npm theo `package-lock.json`.
3. `npm ci`: cài đúng dependency trong lockfile.
4. `npm run lint`: kiểm tra bằng Oxlint.
5. `npm run test:ci`: chạy test Node, in kết quả ra console và ghi JUnit XML. npm tự chạy `pretest:ci` để tạo thư mục báo cáo trên Windows/Linux.
6. `npm run build`: build React/Vite.
7. Upload báo cáo test đã tạo, kể cả khi test/build lỗi; upload `dist` khi các bước kiểm tra và build thành công.

`npm test` vẫn là lệnh kiểm thử nhanh như trước. `test:ci` chạy cùng tập test và bổ sung báo cáo, không gọi API Laravel thật.

Các action trong YAML được ghim bằng commit SHA. Khi nâng phiên bản, kiểm tra SHA trong repository chính thức và cập nhật chú thích phiên bản cùng lúc.

## Đọc kết quả trên GitHub

Mở [Actions của repository](https://github.com/QuangDinh999/IT-HelpDeskManagement/actions), chọn **Helpdesk CI**, rồi chọn commit/lượt chạy trên `quangdh`.

- Check xanh: tất cả bước trong job đã hoàn tất thành công.
- Check đỏ: mở job và bước lỗi để đọc console; sửa mã nguồn hoặc cấu hình rồi push lại.
- Lượt bị hủy: thường do có commit mới hơn trên cùng nhánh/sự kiện.
- Mục **Artifacts** có `backend-test-results`, `frontend-test-results` và `frontend-dist-<commit SHA>` khi các file tương ứng đã được tạo. Artifact được giữ 7 ngày.

XML chứa tên test và kết quả assertions; có thể tải về để đọc bằng công cụ hỗ trợ JUnit. Không upload `.env`, `vendor`, `node_modules` hoặc Laravel runtime logs.

## Chạy kiểm tra tương ứng ở máy local

Từ thư mục gốc:

```powershell
cd BackEnd-LV
composer validate --strict
composer test

cd ..\FrontEnd-RJ
npm run lint
npm run test:ci
npm run build
```

Khi cần cài mới dependency, dùng `composer install` và `npm ci` trong thư mục tương ứng. `npm ci` cài lại dependency frontend theo lockfile. Báo cáo test local được `.gitignore` loại trừ.

## Điều kiện merge và phạm vi tiếp theo

Workflow báo trạng thái kiểm tra, chưa tự bật quy tắc chặn merge. Chủ repository có thể cấu hình Ruleset/Branch protection yêu cầu hai check trên sau khi chúng xuất hiện ở lượt chạy đầu tiên. [GitHub: required status checks](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/about-protected-branches#require-status-checks-before-merging)

Job image Laravel bổ sung một PostgreSQL có pgvector riêng, chạy migration và kiểm tra API/RAG qua HTTP. Job này xác nhận phép tính pgvector và tìm từ khóa thật ở chế độ `search`. Bộ Feature chính tiếp tục dùng SQLite. Phần giao diện trình duyệt và RAG OpenAI thật nằm ngoài smoke test hiện tại.
