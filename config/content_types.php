<?php

/*
|--------------------------------------------------------------------------
| Content types
|--------------------------------------------------------------------------
|
| Platforms are the parents, content types the children. This list is what the
| "Content type" picker, the previews, the validation and the reports are built from.
|
| To add a type (e.g. a YouTube Short) add one entry below; no other code is needed
| unless it needs a brand new preview layout.
|
|   key      unique, never rename or remove one that is in use (existing content keeps it)
|   label    shown under its platform
|   icon     image | carousel | reel | story | feed | video | text | flyer | kit
|   preview  feed | vertical | story | text | landscape | document   (layout of the live preview)
|   media    [minimum, maximum] number of Google Drive links (a minimum of 0 makes media optional)
|   caption  required? and the character limit
|   text     optional: false = no caption or tags, only media and a note (flyer, sales kit)
|   thread   optional: the most entries a thread may have (the first post plus the ones added after it)
|   variants optional: the most caption texts to choose from (the main caption plus the ones added after it), e.g. Meta Ads
|
| A platform with 'prefix' => false shows type labels on their own ("Flyer").
|
*/

return [

    'platforms' => [

        'instagram' => [
            'label' => 'Instagram',
            'types' => [
                'instagram_single' => ['label' => 'Single Post', 'icon' => 'image', 'preview' => 'feed', 'media' => [1, 1], 'caption' => ['required' => true, 'limit' => 2200]],
                'instagram_carousel' => ['label' => 'Carousel', 'icon' => 'carousel', 'preview' => 'feed', 'media' => [2, 20], 'caption' => ['required' => true, 'limit' => 2200]],
                'instagram_reel' => ['label' => 'Reel', 'icon' => 'reel', 'preview' => 'vertical', 'media' => [1, 1], 'caption' => ['required' => true, 'limit' => 2200]],
                'instagram_story' => ['label' => 'Story', 'icon' => 'story', 'preview' => 'story', 'media' => [1, 1], 'caption' => ['required' => false, 'limit' => 2200]],
            ],
        ],

        'facebook' => [
            'label' => 'Facebook',
            'types' => [
                'facebook_feed' => ['label' => 'Feed', 'icon' => 'feed', 'preview' => 'feed', 'media' => [1, 10], 'caption' => ['required' => true, 'limit' => 5000]],
                'facebook_reel' => ['label' => 'Reel', 'icon' => 'reel', 'preview' => 'vertical', 'media' => [1, 1], 'caption' => ['required' => true, 'limit' => 5000]],
                'facebook_story' => ['label' => 'Story', 'icon' => 'story', 'preview' => 'story', 'media' => [1, 1], 'caption' => ['required' => false, 'limit' => 5000]],
            ],
        ],

        'tiktok' => [
            'label' => 'TikTok',
            'types' => [
                'tiktok_video' => ['label' => 'Video', 'icon' => 'video', 'preview' => 'vertical', 'media' => [1, 1], 'caption' => ['required' => true, 'limit' => 2200]],
                'tiktok_carousel' => ['label' => 'Carousel', 'icon' => 'carousel', 'preview' => 'vertical', 'media' => [2, 35], 'caption' => ['required' => true, 'limit' => 2200]],
            ],
        ],

        'threads' => [
            'label' => 'Threads',
            'types' => [
                'threads_post' => ['label' => 'Post', 'icon' => 'text', 'preview' => 'text', 'media' => [0, 20], 'caption' => ['required' => true, 'limit' => 500], 'thread' => 20],
            ],
        ],

        'twitter' => [
            'label' => 'Twitter',
            'types' => [
                'twitter_post' => ['label' => 'Post', 'icon' => 'text', 'preview' => 'text', 'media' => [0, 4], 'caption' => ['required' => true, 'limit' => 280], 'thread' => 20],
            ],
        ],

        'youtube' => [
            'label' => 'YouTube',
            'types' => [
                'youtube_video' => ['label' => 'Video', 'icon' => 'video', 'preview' => 'landscape', 'media' => [1, 1], 'caption' => ['required' => true, 'limit' => 5000]],
                'youtube_short' => ['label' => 'Short', 'icon' => 'reel', 'preview' => 'vertical', 'media' => [1, 1], 'caption' => ['required' => true, 'limit' => 5000]],
                'youtube_community' => ['label' => 'Community Post', 'icon' => 'text', 'preview' => 'text', 'media' => [0, 5], 'caption' => ['required' => true, 'limit' => 5000]],
            ],
        ],

        'meta_ads' => [
            'label' => 'Meta Ads',
            'prefix' => false,
            'types' => [
                'meta_ads_single' => ['label' => 'Single Post Meta Ads', 'icon' => 'image', 'preview' => 'feed', 'media' => [1, 1], 'caption' => ['required' => true, 'limit' => 2200], 'variants' => 5],
                'meta_ads_carousel' => ['label' => 'Carousell Meta Ads', 'icon' => 'carousel', 'preview' => 'feed', 'media' => [2, 10], 'caption' => ['required' => true, 'limit' => 2200], 'variants' => 5],
                'meta_ads_reel' => ['label' => 'Reel Meta Ads', 'icon' => 'reel', 'preview' => 'vertical', 'media' => [1, 1], 'caption' => ['required' => true, 'limit' => 2200], 'variants' => 5],
            ],
        ],

        'other' => [
            'label' => 'Other',
            'prefix' => false,
            'types' => [
                'other_flyer' => ['label' => 'Flyer', 'icon' => 'flyer', 'preview' => 'document', 'media' => [1, 5], 'caption' => ['required' => false, 'limit' => 2200], 'text' => false, 'category' => 'flyer_banner'],
                'other_banner' => ['label' => 'Banner', 'icon' => 'flyer', 'preview' => 'document', 'media' => [1, 5], 'caption' => ['required' => false, 'limit' => 2200], 'text' => false, 'category' => 'flyer_banner'],
                'other_sales_kit' => ['label' => 'Sales Kit', 'icon' => 'kit', 'preview' => 'document', 'media' => [1, 20], 'caption' => ['required' => false, 'limit' => 2200], 'text' => false, 'category' => 'other'],
            ],
        ],

    ],

];
