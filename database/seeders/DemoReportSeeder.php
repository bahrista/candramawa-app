<?php

namespace Database\Seeders;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\ContentPlanRevision;
use App\Models\User;
use App\Support\RichText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * A bigger data set for building dashboards and reports, modelled on the team's own content plan sheet:
 * one agency brand, 8 team members, 10 content pillars and about 68 content plans from July 2026 to
 * January 2027 in every status, with review and approval timestamps and some revision requests.
 *
 *   php artisan db:seed --class=DemoReportSeeder
 *
 * Safe to run again (it updates what it created before). Never runs in production.
 * The team members are demo accounts: username in lowercase (ipung, dede, ...), password "password".
 * "Published" rows of the sheet are seeded as Published (marked by the plan's publisher a little after the publish time).
 */
class DemoReportSeeder extends Seeder
{
    private const BRAND = 'Candramawa Digital (contoh)';

    /** name => roles on the brand. */
    private const TEAM = [
        'Ipung' => [BrandRole::ContentManager, BrandRole::Copywriter, BrandRole::MultimediaCreator],
        'Dede' => [BrandRole::ContentManager, BrandRole::Copywriter],
        'Mahsya' => [BrandRole::ContentManager, BrandRole::Copywriter, BrandRole::Publisher],
        'Silvi' => [BrandRole::ContentManager, BrandRole::Copywriter],
        'Farhan' => [BrandRole::ContentManager, BrandRole::Copywriter, BrandRole::MultimediaCreator, BrandRole::Publisher],
        'Fahriza' => [BrandRole::ContentManager, BrandRole::Copywriter, BrandRole::MultimediaCreator, BrandRole::Publisher],
        'Safitri' => [BrandRole::MultimediaCreator],
        'Dahfin' => [BrandRole::MultimediaCreator],
    ];

    private const PILLARS = [
        'Digital Marketing Insight' => 'Edukasi dan insight marketing (tujuan: Authority)',
        'Business Problem & Solution' => 'Membahas masalah bisnis (tujuan: Relevansi)',
        'Strategy & How-To' => 'Tips dan strategi praktis (tujuan: Expertise)',
        'Case Study & Proof' => 'Hasil kerja dan pengalaman (tujuan: Trust)',
        'Industry & Trend' => 'Tren digital dan industri (tujuan: Awareness)',
        'Candramawa & Service' => 'Brand dan layanan (tujuan: Conversion)',
        'Ride the Wave' => 'Mengikuti tren yang sedang ramai',
        'Marketing Meme' => 'Humor seputar dunia marketing',
        'Behind The Scene' => 'Keseharian tim',
        'Greeting' => 'Ucapan hari besar',
    ];

    private const REVISIONS = [
        'Judul slide pertama kurang kuat, tolong buat lebih menarik.',
        'Mohon cek ulang warna dan kontras teks di slide 3.',
        'Caption terlalu panjang, ringkas dan tambahkan ajakan yang jelas.',
        'Musik terlalu keras di awal video, tolong diturunkan.',
        'Tambahkan logo di pojok kanan bawah sesuai panduan brand.',
        'Data di slide 4 belum ada sumbernya.',
    ];

    /** date|status|title|pillar|format|channels|owner|multimedia|drive. Status: P published, A approved (waiting to be published), R in review, W in production, D draft. */
    private const ROWS = <<<'ROWS'
28-Jul-2026|P|3 Tanda Bisnismu Butuh Digital Marketing|Candramawa & Service|C|IG,FB,TH|Farhan|Farhan|d:1IuTrT3hLKAyBbZD02q5SgBOXpznCuVDF
04-Aug-2026|P|Evolusi Digital Marketing Indonesia|Digital Marketing Insight|C|IG,FB,TH|Farhan|Farhan|d:18XxaPxoJLqLiZxlh6XXxkUMmDdoje3Rr
05-Aug-2026|P|Kamu Tim Indomie atau Tim Mie Sedap|Industry & Trend|C|IG,FB|Fahriza|Fahriza|d:1IxwC1vAfFCg-VBy7SrTINT2fddGg-Vjq
10-Aug-2026|P|Hari Kebangkitan Teknologi Nasional: marketing juga harus beradaptasi|Greeting|S|IG,FB,TH|Ipung|Safitri|d:1egWi_cYGRDB_msHi07jRf5H8FCddvp6t
10-Aug-2026|P|Spiderman: Butuh Digital Marketing Candramawa-In|Ride the Wave|C|IG,FB|Fahriza|Fahriza|d:1F7VbJJYqoeIcSQrCX7hoXG6cJyYSXnMX
12-Aug-2026|P|Reels: Yang Viral Asep Ayam Imam Bawang|Ride the Wave|R|IG,FB|Fahriza|Fahriza|d:1-_Z15I7ckc2B8-dX1tV_OJpJmmkIahqI
12-Aug-2026|P|Jasa Website Development Bogor: Panduan Memilih Vendor yang Tepat|Digital Marketing Insight|A|WEB|Ipung|Ipung|f:1oHRs3rLkSx8SliOjD0SQRiqN-Fwxi6IZ
14-Aug-2026|P|Konten Kimpul|Ride the Wave|C|IG,FB|Fahriza|Fahriza|d:1amnDL0X68nCTgUt0U6xgioV6BjMw8XOP
14-Aug-2026|P|Fakta Sejarah Iklan|Digital Marketing Insight|R|IG,FB|Farhan|Farhan|d:1PU56AobnBeUtFFVt7XxneB0gt8caig6o
14-Aug-2026|P|Instagram Ganti Logo|Ride the Wave|S|IG,FB,TH|Ipung|Dahfin|f:1Ho9VIJLpSzhizmIG7aIQP5_U8x0U_c40
15-Aug-2026|P|Reels: Setiap kali mau bikin brief konten|Ride the Wave|R|IG,FB|Farhan|Farhan|d:1bmLiTyWe0hKEbN7JNKpOlVWGpSkuZyHx
15-Aug-2026|P|Setiap Brand Itu Unik|Candramawa & Service|C|IG,FB|Mahsya|Dahfin|d:1T0XUjCnbv5FIyYbuvohqNeov7phy3Hsu
16-Aug-2026|P|Keunggulan WordPress untuk Website Bisnis: Fleksibel, SEO-Friendly|Digital Marketing Insight|A|WEB|Ipung|Ipung|f:1phrobEwIDpOk9YrQVfhx63-dCB9c27WL
16-Aug-2026|P|Bangun Engagement Yang Sehat|Digital Marketing Insight|C|IG,FB|Mahsya|Dahfin|d:1LCaFcFqDS2ACGMLdnsuvDTecec87WKJZ
17-Aug-2026|P|Kenapa Betah Kerja di Sini|Behind The Scene|R|IG,FB|Farhan|Fahriza|d:1anRZdtV3DbrByUgCpFjCKe60KAjfTgwM
17-Aug-2026|P|Greetings 17 Agustus|Greeting|S|IG,FB|Farhan|Farhan|d:10Y9n4YVLK_u_1ww2Htj_kw8qZ2ZBIWD4
18-Aug-2026|P|POV: Nyapa Atasan Candramawa|Marketing Meme|R|IG,TT|Farhan|Farhan|d:1oDKH-JRuHZyNHFXIkTb7zbPucj-W0IDn
18-Aug-2026|P|Website Travel Umrah: Bukan Sekadar Company Profile|Digital Marketing Insight|A|WEB|Ipung|Ipung|f:1OiCSjNcWmEKZBjN4vGZ-I94KBLppPtOK
19-Aug-2026|P|Social Media Marketing Gak Cuma Posting Doang|Business Problem & Solution|C|IG,FB,TH|Ipung|Dahfin|d:1pz6G0MFQZ0zmA2eCWDB5BrBAtFCgu29U
19-Aug-2026|P|Setelah diserbu revisi brief hari ini|Marketing Meme|R|IG,FB|Fahriza|Fahriza|d:1ecEUf7YPQsUxjT8H2GHk4lu5rQipSNY8
20-Aug-2026|P|Truk Oleng|Marketing Meme|R|TT,IG,FB,TH|Ipung|Ipung|f:1j_jyqtqcRp_ysMHMHgs9A7sotCl7kwIT
20-Aug-2026|P|Day 1 Jadi Admin|Ride the Wave|R|IG,FB|Farhan|Farhan|-
20-Aug-2026|P|Terbangin Banner Candramawa di Langit|Marketing Meme|S|IG,FB|Mahsya|Fahriza|-
23-Aug-2026|P|POV Jadi Content Planner Gaboleh Galau|Ride the Wave|R|IG,FB|Mahsya|Fahriza|-
31-Aug-2026|P|Bikin Konten Bentar Yuk|Ride the Wave|R|IG,FB|Farhan|Farhan|-
01-Sep-2026|P|Types of brand we've worked with|Candramawa & Service|C|IG,FB|Mahsya|Dahfin|d:1sw-mIV1bugJMqaNA-dPFRYSOhlbB40Vt
02-Sep-2026|P|Jangan Remehin Brand Kecil|Business Problem & Solution|C|IG,FB|Mahsya|Dahfin|d:1xHRpeWZKYNk0MLzTLzbVeFX4GdEMbl42
04-Sep-2026|P|Website Lemot 3 Detik Bisa Bikin Customer Kabur|Digital Marketing Insight|C|IG,FB|Mahsya|Dahfin|d:1WihoDoNzlVRLIDYJ9b3WAQUMj4NBld1X
06-Sep-2026|P|Combo yang gak pernah meleset|Ride the Wave|C|IG,FB|Mahsya|Dahfin|d:1AyI5b3wbsyWcI1SXRYMpmKoXUYR0E5EH
07-Sep-2026|P|Funnel Itu Apasih? 30 Detik Tanpa Istilah Ribet|Digital Marketing Insight|C|IG,FB|Mahsya|Dahfin|d:1PCLEn16ROxgSBvWHXJZD-bX3FuYZ0u6Q
12-Sep-2026|P|Things My Agency Life Did But I Still Stayed|Ride the Wave|C|IG,FB|Mahsya|Dahfin|d:1t2lnj0uLt1EuSNNteRjLPSA86e3Ssr2a
13-Sep-2026|P|Medsos sudah dikelola sebagai aset bisnis, atau masih personal?|Digital Marketing Insight|C|IG,FB|Mahsya|Dahfin|d:1ji0nBoViNfouZudaQdGGkq1qXbk7mk-o
15-Sep-2026|P|Cek Skor Digital Presence BrandMu|Ride the Wave|S|IG,FB|Mahsya|Dahfin|d:1rFdw1WHuMkM4ESVfYP01i6FAnUJVKOV0
17-Sep-2026|R|[Nominal] di Tangan [Sosok]|Ride the Wave|C|IG,FB|Mahsya|Dahfin|d:17Q9WskJRM8BeWituawdu1M2mJI2B_Pln
20-Sep-2026|P|Tebak Mana Headline Yang Lebih Convert?|Ride the Wave|S|IG,FB|Mahsya|Dahfin|d:14vY-3kWlxqxP5uS0GIY4TGYn1TP4nkx9
23-Sep-2026|P|Trend MISALLL|Ride the Wave|C|IG,FB|Mahsya|Dahfin|d:1LrMuB3jIBBUfu0iyxBceVnumlN32qZaP
24-Sep-2026|R|Ads Travel Umrah|Candramawa & Service|S|IG,FB|Silvi|Safitri|-
24-Sep-2026|R|Ads Property|Candramawa & Service|S|IG,FB|Silvi|Safitri|-
24-Sep-2026|R|Ads FNB|Candramawa & Service|S|IG,FB|Silvi|Safitri|-
26-Sep-2026|P|Put Your Finger Down|Ride the Wave|C|IG,FB|Mahsya|Dahfin|-
28-Sep-2026|P|Gatau Orang, Gatau Ultramen|Ride the Wave|C|IG,FB|Mahsya|Dahfin|-
01-Oct-2026|P|Blunder Lagi Blunder Lagi|Ride the Wave|C|IG,FB|Mahsya|Dahfin|-
03-Oct-2026|P|Bukan Cuma Agency, Tapi..|Candramawa & Service|C|IG,FB|Dede|Dahfin|-
17-Oct-2026|P|Kapan Bisa Ketemu?|Marketing Meme|R|IG,FB|Dede|Fahriza|-
21-Oct-2026|P|Banyak Brand Kaya Hasil Copy paste|Digital Marketing Insight|C|IG,FB|Dede|Dahfin|-
22-Oct-2026|D|Our Screen Looks Like|Candramawa & Service|C|IG,FB|Dede|Dahfin|-
24-Oct-2026|P|Bunyi Bunyian CMK|Behind The Scene|C|IG,FB|Silvi|Safitri|-
17-Nov-2026|P|Pitch Deck - Digital Marketing Strategy Proposal|Case Study & Proof|C|IG,FB|Silvi|Safitri|-
20-Nov-2026|P|Pitch Deck - Sisi Kota Camping Ground|Case Study & Proof|C|IG,FB|Silvi|Safitri|-
27-Nov-2026|P|5 Kesalahan Iklan Meta yang Bikin Budget Bocor|Strategy & How-To|C|IG,FB,TH|Dede|Dahfin|-
02-Dec-2026|P|Studi Kasus: Naik 3x Lipat Leads dalam 60 Hari|Case Study & Proof|C|IG,FB|Silvi|Safitri|-
05-Dec-2026|P|Behind The Scene: Hari Shooting Konten|Behind The Scene|R|IG,FB,TT|Farhan|Fahriza|-
08-Dec-2026|A|Cara Menyusun Content Calendar yang Realistis|Strategy & How-To|C|IG,FB,TH|Mahsya|Dahfin|-
10-Dec-2026|A|Tren Marketing 2027 yang Wajib Dicoba|Industry & Trend|C|IG,FB,TH|Ipung|Safitri|-
12-Dec-2026|R|Review Kinerja Konten Semester 2|Case Study & Proof|C|IG,FB|Silvi|Safitri|-
14-Dec-2026|R|Meme Revisi Tengah Malam|Marketing Meme|R|IG,TT|Farhan|Fahriza|-
16-Dec-2026|W|Promo Akhir Tahun: Paket Social Media Management|Candramawa & Service|S|IG,FB|Dede|Dahfin|-
18-Dec-2026|W|Rekap Konten Terbaik 2026|Behind The Scene|C|IG,FB,TH|Mahsya|Dahfin|-
20-Dec-2026|W|Spill Tools Kerja Tim Konten|Digital Marketing Insight|C|IG,FB|Ipung|Safitri|-
22-Dec-2026|D|Greetings Hari Ibu|Greeting|S|IG,FB,TH|Silvi|Safitri|-
24-Dec-2026|W|Greetings Natal|Greeting|S|IG,FB|Dede|Dahfin|-
26-Dec-2026|D|Resolusi Brand 2027: Mulai dari Mana?|Business Problem & Solution|C|IG,FB,TH|Mahsya|Dahfin|-
28-Dec-2026|D|Flashback: Kolaborasi Paling Berkesan|Case Study & Proof|R|IG,FB,TT|Farhan|Fahriza|-
31-Dec-2026|D|Countdown Tahun Baru 2027|Greeting|S|IG,FB,TH|Silvi|Safitri|-
02-Jan-2027|D|Kick-off 2027: Target dan Rencana Konten|Candramawa & Service|C|IG,FB|Ipung|Ipung|-
05-Jan-2027|D|Kesalahan Brand Baru di Tahun Pertama|Business Problem & Solution|C|IG,FB,TH|Dede|Dahfin|-
08-Jan-2027|D|Marketing Meme: Hari Pertama Kerja|Marketing Meme|R|IG,TT|Farhan|Fahriza|-
12-Jan-2027|D|Jasa Website Bisnis: Apa Saja yang Kamu Dapat?|Candramawa & Service|A|WEB|Ipung|Ipung|-
ROWS;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('The demo data is not made in production.');

            return;
        }

        $admin = User::query()->where('role', User::ROLE_SUPERADMIN)->orderBy('id')->first();
        if (! $admin) {
            $this->command?->error('Create a Superadmin first: php artisan app:create-superadmin');

            return;
        }

        $brand = Brand::query()->firstOrCreate(
            ['name' => self::BRAND],
            ['description' => 'Agensi digital marketing contoh, data diadaptasi dari sheet content plan.', 'color' => '#2f5d8a'],
        );
        $brand->forceFill(['created_by' => $brand->created_by ?: $admin->id])->save();

        foreach ([BrandRole::BrandOwner, BrandRole::ContentManager, BrandRole::Publisher] as $role) {
            BrandMember::query()->firstOrCreate(['brand_id' => $brand->id, 'user_id' => $admin->id, 'role' => $role]);
        }

        $people = [];
        foreach (self::TEAM as $name => $roles) {
            $user = User::query()->firstOrCreate(
                ['username' => strtolower($name)],
                User::factory()->make(['name' => $name, 'username' => strtolower($name), 'email' => strtolower($name).'@demo.test', 'job_title' => 'Tim Candramawa Digital'])->makeVisible('password')->toArray(),
            );
            foreach ($roles as $role) {
                BrandMember::query()->firstOrCreate(['brand_id' => $brand->id, 'user_id' => $user->id, 'role' => $role]);
            }
            $people[$name] = $user;
        }

        $pillars = [];
        foreach (self::PILLARS as $name => $description) {
            $pillars[$name] = BrandContentPillar::query()->firstOrCreate(['brand_id' => $brand->id, 'name' => $name], ['description' => $description]);
        }

        $count = 0;
        foreach (preg_split('/\R/', trim(self::ROWS)) as $line) {
            [$date, $status, $title, $pillar, $format, $channels, $owner, $creator, $drive] = explode('|', $line);
            $publisher = [$people['Farhan'], $people['Fahriza'], $people['Mahsya']][crc32($title) % 3];
            $this->plan($brand, $admin, $publisher, $pillars[$pillar], $people[$owner], $people[$creator], $date, $status, $title, $format, explode(',', $channels), $drive);
            $count++;
        }

        $this->command?->info('Report demo data ready: brand "'.self::BRAND."\" with {$count} content plans and ".count($people).' team members (password "password").');
    }

    private function link(string $drive, int $n): string
    {
        if ($drive !== '-') {
            return str_starts_with($drive, 'd:')
                ? 'https://drive.google.com/drive/folders/'.substr($drive, 2).'?usp=sharing'
                : 'https://drive.google.com/file/d/'.substr($drive, 2).'/view?usp=sharing';
        }

        return 'https://drive.google.com/file/d/'.str_pad('ReportDemo'.$n, 33, 'x').'/view?usp=sharing';
    }

    /** @param  list<string>  $channels */
    private function plan(Brand $brand, User $admin, User $publisher, BrandContentPillar $pillar, User $owner, User $creator, string $date, string $code, string $title, string $format, array $channels, string $drive): void
    {
        $status = match ($code) {
            'P' => ContentStatus::Published,
            'A' => ContentStatus::Approved,
            'R' => ContentStatus::InReview,
            'W' => ContentStatus::InProduction,
            default => ContentStatus::Draft,
        };
        $seed = crc32($title);
        $tz = config('content.timezone');
        $publish = CarbonImmutable::createFromFormat('d-M-Y', $date, $tz)->setTime([9, 12, 15, 18, 19][$seed % 5], 0);

        $production = $publish->subDays(7 + $seed % 4);
        $submitted = $production->addDays(2 + $seed % 4)->addHours($seed % 7);
        $approved = $submitted->addDays($seed % 3)->addHours(2 + $seed % 5);
        if ($seed % 7 === 0) {
            // a few plans are sent to review late, after the deadline (the day before publishing)
            $submitted = $publish->subHours(20);
            $approved = $publish->subHours(15);
        }

        $plan = ContentPlan::query()->firstOrNew(['brand_id' => $brand->id, 'title' => $title]);
        $plan->fill([
            'content_pillar_id' => $pillar->id,
            'brief' => RichText::clean('<p>Pilar: <strong>'.e($pillar->name).'</strong>. Brief lengkap ada di Google Doc tim konten.</p><ul><li>Gunakan bahasa santai namun profesional</li><li>Tutup dengan ajakan DM Candramawa Digital</li></ul>'),
            'brief_references' => [],
            'deadline_mode' => ContentPlan::DEADLINE_AUTO,
            'multimedia_creator_id' => $creator->id,
            'copywriter_id' => $owner->id,
            'publisher_id' => $publisher->id,
        ]);

        $started = $status !== ContentStatus::Draft;
        $inReviewOrLater = in_array($status, [ContentStatus::InReview, ContentStatus::Approved, ContentStatus::Published], true);
        $approvedStage = in_array($status, [ContentStatus::Approved, ContentStatus::Published], true);
        $publishedAt = $publish->addMinutes(5 + $seed % 50);
        $plan->forceFill([
            'content_manager_id' => $owner->id,
            'status' => $status,
            'publish_at' => $publish->utc(),
            'deadline_at' => $publish->subHours(config('content.deadline_hours'))->utc(),
            'production_started_at' => $started ? $production->utc() : null,
            'review_submitted_at' => $inReviewOrLater ? $submitted->utc() : null,
            'approved_at' => $approvedStage ? $approved->utc() : null,
            'approved_by' => $approvedStage ? $admin->id : null,
            'published_at' => $status === ContentStatus::Published ? $publishedAt->utc() : null,
            'published_by' => $status === ContentStatus::Published ? $publisher->id : null,
            'created_at' => $publish->subDays(10 + $seed % 5)->utc(),
            'updated_at' => ($status === ContentStatus::Published ? $publishedAt : ($approvedStage ? $approved : ($inReviewOrLater ? $submitted : $production)))->utc(),
        ]);
        $plan->save();

        $this->posts($plan, $title, $pillar->name, $format, $channels, $drive, $status);

        // about one in four reviewed plans was sent back once before it was approved
        $plan->revisions()->delete();
        if ($inReviewOrLater && $seed % 4 === 0) {
            $revision = new ContentPlanRevision(['content_plan_id' => $plan->id, 'user_id' => $admin->id, 'comment' => self::REVISIONS[$seed % count(self::REVISIONS)]]);
            $revision->created_at = $submitted->addHours(3)->utc();
            $revision->save();
        }
    }

    /** @param  list<string>  $channels */
    private function posts(ContentPlan $plan, string $title, string $pillar, string $format, array $channels, string $drive, ContentStatus $status): void
    {
        $types = [];
        foreach ($channels as $channel) {
            $types[] = match ([$channel, $format]) {
                ['IG', 'C'] => 'instagram_carousel',
                ['IG', 'R'] => 'instagram_reel',
                ['IG', 'S'] => 'instagram_single',
                ['FB', 'R'] => 'facebook_reel',
                ['FB', 'C'], ['FB', 'S'] => 'facebook_feed',
                ['TT', 'R'] => 'tiktok_video',
                ['TT', 'C'] => 'tiktok_carousel',
                ['TH', 'C'], ['TH', 'R'], ['TH', 'S'] => 'threads_post',
                ['WEB', 'A'] => 'other_flyer',
                default => null,
            };
        }
        $types = array_values(array_filter(array_unique($types)));
        $plan->posts()->whereNotIn('content_type', $types)->delete();

        $hasContent = $status !== ContentStatus::Draft;
        $hasText = in_array($status, [ContentStatus::InReview, ContentStatus::Approved, ContentStatus::Published], true);
        $tags = ['#candramawadigital', '#adaptasitanpahenti', '#'.strtolower(preg_replace('/[^A-Za-z]/', '', $pillar))];
        $caption = $title."\n\nCerita bisnismu bareng Candramawa Digital. DM kami untuk konsultasi dan mulai atur strategi brand-mu!";

        foreach ($types as $i => $type) {
            $link = $this->link($drive, crc32($title) % 90 + $i);
            $media = $hasContent ? (in_array($type, ['instagram_carousel', 'tiktok_carousel'], true) ? [$link, $link] : [$link]) : [];
            $isFlyer = $type === 'other_flyer';

            $plan->posts()->updateOrCreate(['content_type' => $type], [
                'media_links' => $media,
                'caption' => $isFlyer || ! $hasText ? null : ($type === 'threads_post' ? mb_substr($caption, 0, 480) : $caption),
                'tags' => $isFlyer || ! $hasText ? [] : $tags,
                'note' => $isFlyer ? 'Artikel untuk website (ditampilkan sebagai Flyer karena belum ada tipe Article).' : null,
                'thread' => [],
                'published_url' => $status === ContentStatus::Published ? 'https://www.instagram.com/p/'.Str::random(11).'/' : null,
            ]);
        }
    }
}
