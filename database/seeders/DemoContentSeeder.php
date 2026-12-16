<?php

namespace Database\Seeders;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\BrandKnowledgeItem;
use App\Models\BrandMember;
use App\Models\BrandProduct;
use App\Models\ContentPlan;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Database\Seeder;

/**
 * Sample data to try the previews, the approval page and the text editor:
 *   php artisan db:seed --class=DemoContentSeeder
 * Safe to run again (it updates what it created before). Never runs in production.
 * The Google Drive links are placeholders: replace them with real files that are shared as
 * "Anyone with the link" to see pictures and videos in the preview.
 */
class DemoContentSeeder extends Seeder
{
    private const BRAND = 'Kopi Senja (contoh)';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('The demo data is not made in production.');

            return;
        }

        $owner = User::query()->where('role', User::ROLE_SUPERADMIN)->orderBy('id')->first();
        if (! $owner) {
            $this->command?->error('Create a Superadmin first: php artisan app:create-superadmin');

            return;
        }

        $brand = Brand::query()->firstOrCreate(
            ['name' => self::BRAND],
            ['description' => 'Kedai kopi contoh untuk mencoba Kreata.', 'color' => '#8a5a2b'] + ['created_by' => $owner->id],
        );
        if (! $brand->created_by) {
            $brand->forceFill(['created_by' => $owner->id])->save();
        }
        BrandMember::query()->firstOrCreate(['brand_id' => $brand->id, 'user_id' => $owner->id, 'role' => BrandRole::BrandOwner]);
        foreach ([BrandRole::ContentManager, BrandRole::MultimediaCreator, BrandRole::Copywriter, BrandRole::Publisher] as $role) {
            BrandMember::query()->firstOrCreate(['brand_id' => $brand->id, 'user_id' => $owner->id, 'role' => $role]);
        }

        $promo = BrandContentPillar::query()->firstOrCreate(['brand_id' => $brand->id, 'name' => 'Promotional']);
        $edu = BrandContentPillar::query()->firstOrCreate(['brand_id' => $brand->id, 'name' => 'Educational']);

        $this->knowledge($brand, $owner);
        $this->product($brand, $owner);

        $this->launchPlan($brand, $owner, $promo);
        $this->approvedPlan($brand, $owner, $edu);
        $this->threadPlan($brand, $owner, $edu);

        $this->command?->info('Demo data ready: brand "'.self::BRAND.'" with 3 content plans (In Review, Approved, In Production).');
    }

    private function file(int $n): string
    {
        // 33 characters, shaped like a real Drive file id
        return 'https://drive.google.com/file/d/'.str_pad('DemoFile'.$n, 33, 'x').'/view?usp=sharing';
    }

    private function plan(Brand $brand, User $owner, BrandContentPillar $pillar, string $title, ContentStatus $status, int $days, string $brief): ContentPlan
    {
        $plan = ContentPlan::query()->firstOrNew(['brand_id' => $brand->id, 'title' => $title]);
        $plan->fill([
            'content_pillar_id' => $pillar->id,
            'brief' => RichText::clean($brief),
            'brief_references' => [],
            'deadline_mode' => ContentPlan::DEADLINE_AUTO,
            'multimedia_creator_id' => $owner->id,
            'copywriter_id' => $owner->id,
            'publisher_id' => $owner->id,
        ]);
        $plan->forceFill([
            'content_manager_id' => $owner->id,
            'status' => $status,
            'publish_at' => now(config('content.timezone'))->addDays($days)->setTime(9, 0), // 09:00 in the content time zone
            'deadline_at' => now(config('content.timezone'))->addDays($days)->setTime(9, 0)->subHours(config('content.deadline_hours')),
            'production_started_at' => now()->subDay(),
            'review_submitted_at' => $status === ContentStatus::InProduction ? null : now()->subHours(3),
            'approved_at' => $status === ContentStatus::Approved ? now()->subHour() : null,
            'approved_by' => $status === ContentStatus::Approved ? $owner->id : null,
        ])->save();

        return $plan;
    }

    /** @param  array<string, array<string, mixed>>  $posts */
    private function posts(ContentPlan $plan, array $posts): void
    {
        $plan->posts()->whereNotIn('content_type', array_keys($posts))->delete();

        foreach ($posts as $type => $data) {
            $plan->posts()->updateOrCreate(['content_type' => $type], $data + ['media_links' => [], 'caption' => null, 'tags' => [], 'note' => null, 'thread' => []]);
        }
    }

    private function launchPlan(Brand $brand, User $owner, BrandContentPillar $pillar): void
    {
        $plan = $this->plan($brand, $owner, $pillar, 'Peluncuran Es Kopi Gula Aren (semua platform)', ContentStatus::InReview, 5,
            '<h2>Pesan utama</h2><p>Kenalkan <strong>Es Kopi Gula Aren</strong>, menu baru yang segar dan tidak terlalu manis.</p><ul><li>Nada: hangat dan santai</li><li>Ajak pengikut mencoba di akhir pekan</li><li>Sertakan harga <em>Rp 25.000</em></li></ul><blockquote>Jangan menyebut promo di luar yang disetujui.</blockquote>');

        $caption = "Es Kopi Gula Aren sudah hadir ☕\nManisnya pas, segarnya terasa. Mampir akhir pekan ini ya!";
        $this->posts($plan, [
            'instagram_single' => ['media_links' => [$this->file(1)], 'caption' => $caption, 'tags' => ['#kopisenja', '#esKopi', '@kopisenja.id'], 'note' => 'Posting pukul 09.00. Foto utama: gelas di meja kayu.'],
            'instagram_carousel' => ['media_links' => [$this->file(2), $this->file(3), $this->file(4)], 'caption' => "3 alasan jatuh cinta pada Es Kopi Gula Aren.\nGeser untuk lihat semuanya →", 'tags' => ['#kopisenja', '#menubaru']],
            'instagram_reel' => ['media_links' => [$this->file(5)], 'caption' => 'Proses bikin Es Kopi Gula Aren dalam 15 detik.', 'tags' => ['#reels', '#kopisenja'], 'note' => 'Musik: instrumental santai, tanpa lirik.'],
            'instagram_story' => ['media_links' => [$this->file(6)], 'caption' => null, 'note' => 'Tambahkan stiker tautan ke menu.'],
            'facebook_feed' => ['media_links' => [$this->file(7)], 'caption' => "Menu baru di Kopi Senja: Es Kopi Gula Aren.\nCoba sekarang dan ceritakan rasanya di kolom komentar.", 'tags' => ['#kopisenja']],
            'tiktok_video' => ['media_links' => [$this->file(8)], 'caption' => 'POV: kamu baru nyoba Es Kopi Gula Aren 😍', 'tags' => ['#fyp', '#kopitiktok']],
            'threads_post' => ['media_links' => [$this->file(9)], 'caption' => 'Pertanyaan hari ini: kopi susu atau kopi hitam?', 'tags' => ['#kopisenja'], 'thread' => [
                ['caption' => 'Kami mulai dari yang paling sederhana: biji pilihan dari petani lokal.', 'media_links' => []],
                ['caption' => 'Lalu gula aren asli, bukan sirup. Itulah rahasia rasanya.', 'media_links' => [$this->file(10)]],
            ]],
            'twitter_post' => ['media_links' => [], 'caption' => 'Menu baru: Es Kopi Gula Aren. Manis pas, segar. Mulai hari ini di Kopi Senja.', 'tags' => ['#kopisenja'], 'thread' => [
                ['caption' => 'Dibuat dari biji lokal dan gula aren asli. Coba dulu, baru percaya.', 'media_links' => [$this->file(11)]],
            ]],
            'youtube_video' => ['media_links' => [$this->file(12)], 'caption' => "Es Kopi Gula Aren: cara membuat dan rahasia rasanya\n\nDi video ini kami tunjukkan resep lengkapnya, dari memilih biji sampai menyajikan.", 'tags' => ['#kopi', '#resep'], 'note' => 'Thumbnail menyusul dari tim desain.'],
            'youtube_short' => ['media_links' => [$this->file(13)], 'caption' => 'Es Kopi Gula Aren dalam 30 detik #shorts', 'tags' => ['#shorts']],
            'youtube_community' => ['media_links' => [$this->file(14)], 'caption' => 'Menurut kalian, topping apa yang cocok untuk Es Kopi Gula Aren? Tulis di komentar.', 'tags' => []],
            'other_flyer' => ['media_links' => [$this->file(15), $this->file(16)], 'note' => 'Cetak A5, kertas art paper 150 gsm, 200 lembar.'],
            'other_sales_kit' => ['media_links' => [$this->file(17)], 'note' => 'Untuk tim sales: berisi daftar harga dan contoh penawaran.'],
        ]);
    }

    private function approvedPlan(Brand $brand, User $owner, BrandContentPillar $pillar): void
    {
        $plan = $this->plan($brand, $owner, $pillar, 'Tips menyeduh kopi di rumah', ContentStatus::Approved, 2,
            '<p>Seri edukasi singkat untuk pemula. Gunakan bahasa yang mudah dan beri <strong>satu tips</strong> per post.</p>');

        $this->posts($plan, [
            'instagram_single' => ['media_links' => [$this->file(20)], 'caption' => 'Tips 1: gunakan air 92–96°C agar rasa kopi tidak pahit berlebihan.', 'tags' => ['#tipskopi', '#kopisenja']],
            'facebook_feed' => ['media_links' => [$this->file(21)], 'caption' => 'Air yang terlalu panas membuat kopi pahit. Coba 92–96°C.', 'tags' => []],
        ]);
    }

    private function threadPlan(Brand $brand, User $owner, BrandContentPillar $pillar): void
    {
        $plan = $this->plan($brand, $owner, $pillar, 'Utas: sejarah Kopi Senja', ContentStatus::InProduction, 9,
            '<p>Ceritakan awal Kopi Senja dalam bentuk utas di Threads dan Twitter.</p><ol><li>Awal mula</li><li>Tantangan</li><li>Hari ini</li></ol>');

        $this->posts($plan, [
            'threads_post' => ['caption' => '1/ Kopi Senja bermula dari gerobak kecil di depan kampus.', 'tags' => ['#kopisenja'], 'thread' => [
                ['caption' => '2/ Tahun pertama tidak mudah, tapi pelanggan setia terus bertambah.', 'media_links' => []],
                ['caption' => '3/ Hari ini kami punya tiga cabang. Terima kasih sudah menemani.', 'media_links' => [$this->file(30)]],
            ]],
            'twitter_post' => ['caption' => '1/ Kopi Senja bermula dari gerobak kecil di depan kampus.', 'tags' => ['#kopisenja'], 'thread' => [
                ['caption' => '2/ Tahun pertama tidak mudah, tapi pelanggan setia terus bertambah.', 'media_links' => []],
            ]],
        ]);
    }

    private function knowledge(Brand $brand, User $owner): void
    {
        $item = BrandKnowledgeItem::query()->firstOrNew(['brand_id' => $brand->id, 'title' => 'Gaya bahasa (tone of voice)']);
        $item->forceFill([
            'category' => 'Tone of voice',
            'content' => RichText::clean('<h2>Hangat dan santai</h2><p>Kami berbicara seperti teman yang <strong>mengajak ngopi</strong>, bukan seperti iklan.</p><h3>Boleh</h3><ul><li>Sapaan akrab: kak, teman-teman</li><li>Emoji secukupnya</li></ul><h3>Hindari</h3><ul><li>Kata-kata berlebihan seperti "terbaik sedunia"</li></ul>'),
            'links' => [],
            'created_by' => $owner->id,
        ])->save();
    }

    private function product(Brand $brand, User $owner): void
    {
        $item = BrandProduct::query()->firstOrNew(['brand_id' => $brand->id, 'name' => 'Es Kopi Gula Aren']);
        $item->forceFill([
            'type' => 'product',
            'description' => RichText::clean('<p>Es kopi susu dengan <strong>gula aren asli</strong> dan biji kopi lokal. Cocok untuk anak muda yang suka rasa kopi tapi tidak terlalu pahit.</p>'),
            'key_benefits' => RichText::clean('<ul><li>Gula aren asli, bukan sirup</li><li>Biji kopi dari petani lokal</li><li>Tidak terlalu manis</li></ul>'),
            'price' => 'Rp 25.000',
            'links' => [],
            'is_active' => true,
            'created_by' => $owner->id,
        ])->save();
    }
}
