<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\ContentPlan;
use App\Models\MediaFile;
use App\Support\ContentTypes;
use App\Support\LocalTime;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A read-only page anyone with the link can open without an account: live preview, download media,
 * copy caption. The link is a long random token the team creates (and can switch off) per plan.
 */
class PublicShareController extends Controller
{
    private const TOKEN = '/^[A-Za-z0-9]{40}$/';

    private const UPLOAD = '#^/content-media/([A-Za-z0-9]{40}\.(?:jpg|png|webp))$#';

    /** Team members create or switch off the link from the Share menu. */
    public function enable(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('view', $contentPlan);
        abort_if($contentPlan->status === ContentStatus::Draft, 422, 'Drafts cannot be shared publicly.');

        if (! $contentPlan->share_token) {
            $contentPlan->forceFill(['share_token' => Str::random(40)])->save();
        }

        return back()->with('success', 'Public link is on. Anyone with the link can view this content.');
    }

    public function disable(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('view', $contentPlan);
        $contentPlan->forceFill(['share_token' => null])->save();

        return back()->with('success', 'Public link turned off.');
    }

    public function show(string $token): Response
    {
        $plan = $this->plan($token);
        $plan->loadMissing('posts', 'brand');

        $tree = collect(ContentTypes::tree())->flatMap(fn ($p) => collect($p['types']))->keyBy('key');
        $posts = $plan->posts->keyBy('content_type');
        $keys = $plan->contentTypeKeys();

        $media = fn (?string $link) => $link !== null && preg_match(self::UPLOAD, trim($link), $m)
            ? "/s/{$token}/media/{$m[1]}"
            : $link;

        return Inertia::render('Public/Share', [
            'title' => $plan->title,
            'brand' => ['name' => $plan->brand->name, 'color' => $plan->brand->color],
            'publishLabel' => LocalTime::label($plan->publish_at),
            'publishAt' => LocalTime::toInput($plan->publish_at) ?? '',
            'types' => collect($keys)->map(fn ($k) => $tree[$k] ?? null)->filter()->values()->all(),
            'posts' => (object) $plan->posts->mapWithKeys(fn ($post) => [$post->content_type => [
                'media_links' => array_values(array_map($media, $post->media_links ?? [])),
                'caption' => $post->caption ?? '',
                'tags' => $post->tags ?? [],
                'variants' => $post->variants ?? [],
                'thread' => array_map(fn ($e) => [
                    'caption' => $e['caption'] ?? '',
                    'media_links' => array_values(array_map($media, $e['media_links'] ?? [])),
                ], $post->thread ?? []),
            ]])->all(),
        ])->withViewData(['robots' => 'noindex']);
    }

    /** An uploaded photo of this plan (only photos the plan actually uses). */
    public function media(Request $request, string $token, string $name): StreamedResponse
    {
        $plan = $this->plan($token);
        abort_unless(preg_match('/^[A-Za-z0-9]{40}\.(jpg|png|webp)$/', $name), 404);

        $used = $plan->posts()->get()->contains(fn ($post) => str_contains(json_encode([$post->media_links, $post->thread]), "/content-media/{$name}"));
        abort_unless($used, 404);

        $found = Media::contentFile($name);
        abort_if($found === null, 404);

        $original = MediaFile::query()->where('name', $name)->value('original_name');

        return $found[0]->response($found[1], $request->boolean('download') ? ($original ?: $name) : null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    private function plan(string $token): ContentPlan
    {
        abort_unless(preg_match(self::TOKEN, $token), 404);

        return ContentPlan::query()->where('share_token', $token)->where('status', '!=', ContentStatus::Draft->value)->firstOrFail();
    }
}
