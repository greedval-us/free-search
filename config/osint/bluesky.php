<?php

return [
    'parser' => [
        'feed_page_size' => env('OSINT_BLUESKY_PARSER_FEED_PAGE_SIZE'),
        'graph_page_size' => env('OSINT_BLUESKY_PARSER_GRAPH_PAGE_SIZE'),
        'interaction_page_size' => env('OSINT_BLUESKY_PARSER_INTERACTION_PAGE_SIZE'),
        'thread_depth' => env('OSINT_BLUESKY_PARSER_THREAD_DEPTH'),
    ],
    'search_limit_default' => (int) env('OSINT_BLUESKY_SEARCH_LIMIT_DEFAULT', 10),
    'search_limit_max' => (int) env('OSINT_BLUESKY_SEARCH_LIMIT_MAX', 25),
    'default_type' => env('OSINT_BLUESKY_SEARCH_DEFAULT_TYPE', 'posts'),
    'default_sort' => env('OSINT_BLUESKY_SEARCH_DEFAULT_SORT', 'latest'),
];
