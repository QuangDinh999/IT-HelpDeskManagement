<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeArticleVersion;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KnowledgeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('name', 'ADMIN'))->orderBy('id')->firstOrFail();
        $articles = [
            ['VPN-WINDOWS', 'Kiểm tra lỗi VPN 809 trên Windows', 'NETWORK', ['vpn', '809', 'windows', 'kết nối từ xa'], 'ALL_AUTHENTICATED', 'vpn'],
            ['WIFI', 'Wi-Fi có kết nối nhưng không vào được Internet', 'NETWORK', ['wifi', 'wi-fi', 'internet', 'mạng không dây'], 'ALL_AUTHENTICATED', 'wifi'],
            ['OUTLOOK', 'Outlook không đồng bộ thư mới', 'EMAIL', ['outlook', 'email', 'thư', 'đồng bộ'], 'ALL_AUTHENTICATED', 'outlook'],
            ['PRINTER', 'Máy in báo kẹt giấy', 'PRINTER', ['máy in', 'kẹt giấy', 'printer', 'khay giấy'], 'ALL_AUTHENTICATED', 'printer'],
            ['ACCOUNT', 'Không đăng nhập được tài khoản nội bộ', 'ACCOUNT', ['tài khoản', 'đăng nhập', 'mật khẩu', 'account'], 'ALL_AUTHENTICATED', 'account'],
            ['VPN-SUPPORT', 'Quy trình kỹ thuật viên tiếp nhận lỗi VPN 809', 'NETWORK', ['vpn', '809', 'kỹ thuật viên', 'quy trình hỗ trợ'], 'SUPPORT_ONLY', 'vpn-support'],
        ];
        DB::transaction(function () use ($admin, $articles) {
            foreach ($articles as [$code, $title, $category, $keywords, $visibility, $file]) {
                $article = KnowledgeArticle::firstOrCreate(['code' => 'KB-DEMO-'.$code], [
                    'category_id' => Category::where('code', $category)->value('id'), 'visibility' => $visibility, 'created_by' => $admin->id,
                ]);
                if (KnowledgeArticleVersion::where('article_id', $article->id)->exists()) {
                    continue;
                }
                $version = new KnowledgeArticleVersion([
                    'article_id' => $article->id, 'version_number' => 1, 'title' => $title,
                    'content' => file_get_contents(resource_path('knowledge/'.$file.'.md')),
                    'keywords' => $keywords, 'applies_to' => $file === 'vpn' ? ['os' => 'Windows'] : [],
                    'status' => 'APPROVED', 'index_status' => 'PENDING', 'created_by' => $admin->id,
                    'approved_by' => $admin->id, 'approved_at' => now(),
                ]);
                $version->content_hash = $version->inputHash();
                $version->save();
            }
        });
    }
}
