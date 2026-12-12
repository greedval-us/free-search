import type {
    ParserHistoryItem,
    ParserRunPayload,
    ParserStage,
} from '@/types/parser';

export type BlueskyTabValue = 'search' | 'analytics' | 'parser' | 'reports';

export type BlueskyPageProps = {
    searchLimits: { default: number; max: number };
    searchDefaults: { type: BlueskySearchType; sort: BlueskySearchSort };
};

export type BlueskyParserStage = ParserStage<
    'profile' | 'feed' | 'followers' | 'follows' | 'interactions'
>;

type BlueskyParserCounts = {
    processedPosts: number;
    processedAuthoredReplies: number;
    processedReceivedReplies: number;
    processedFollowers: number;
    processedFollows: number;
    processedReactions: number;
};

export type BlueskyParserStatusResponse = ParserRunPayload<BlueskyParserStage> &
    BlueskyParserCounts;

export type BlueskyParserHistoryItem = ParserHistoryItem &
    BlueskyParserCounts & {
        actor: string | null;
    };

export enum BlueskySearchType {
    All = 'all',
    Posts = 'posts',
    Actors = 'actors',
}

export enum BlueskySearchSort {
    Top = 'top',
    Latest = 'latest',
}

export type BlueskyActor = {
    did: string;
    handle: string;
    displayName: string;
    description: string;
    avatar: string;
    banner: string;
    url: string;
    followersCount: number;
    followsCount: number;
    postsCount: number;
    indexedAt: string;
    createdAt: string;
    labels: string[];
};

export type BlueskyActorListPayload = {
    items: BlueskyActor[];
    pagination: {
        limit: number;
        cursor: string | null;
        nextCursor: string | null;
        hasMore: boolean;
    };
    meta: {
        actor: string;
        kind: string;
    };
};

export type BlueskyPost = {
    id: string;
    uri: string;
    cid: string;
    url: string;
    text: string;
    createdAt: string;
    indexedAt: string;
    labels: string[];
    replyCount: number;
    repostCount: number;
    likeCount: number;
    quoteCount: number;
    replyRootUri: string;
    replyParentUri: string;
    languages: string[];
    hashtags: string[];
    mentions: string[];
    links: string[];
    domains: string[];
    media: {
        type: string;
        images: Array<{
            thumb: string;
            fullsize: string;
            alt: string;
        }>;
        video: {
            playlist: string;
            thumbnail: string;
            alt: string;
        };
        external: {
            uri: string;
            title: string;
            description: string;
            thumb: string;
        };
    };
    hasMedia: boolean;
    hasLinks: boolean;
    postType: string;
    author: BlueskyActor;
};

export type BlueskySearchForm = {
    q: string;
    type: BlueskySearchType;
    limit: number;
    sort: BlueskySearchSort;
    language: string;
    author: string;
    mentions: string;
    domain: string;
    url: string;
    tag: string;
    since: string;
    until: string;
};

export type BlueskySearchPayload = {
    posts: BlueskyPost[];
    actors: BlueskyActor[];
    meta: {
        query: string;
        type: BlueskySearchType | string;
        limit: number;
        sort: BlueskySearchSort | string;
    };
    pagination: {
        cursor: string | null;
        posts: {
            nextCursor: string | null;
            hasMore: boolean;
        };
        actors: {
            nextCursor: string | null;
            hasMore: boolean;
        };
    };
};

export type BlueskyInteractionItem = {
    actor: BlueskyActor;
    createdAt: string;
    indexedAt: string;
};

export type BlueskyInteractionPayload = {
    items: BlueskyInteractionItem[];
    pagination: {
        limit: number;
        cursor: string | null;
        nextCursor: string | null;
        hasMore: boolean;
    };
    meta: {
        uri: string;
        kind: string;
    };
};

export type BlueskyThreadNode = BlueskyPost & {
    replies: BlueskyThreadNode[];
};

export type BlueskyThreadPayload = {
    root: BlueskyThreadNode | null;
    ancestors: BlueskyPost[];
    replies: BlueskyThreadNode[];
    meta: {
        uri: string;
        depth: number;
        parentHeight: number;
    };
};

export type BlueskyPostListPayload = {
    items: BlueskyPost[];
    pagination: {
        limit: number;
        cursor: string | null;
        nextCursor: string | null;
        hasMore: boolean;
    };
    meta: {
        actor: string;
        filter?: string | null;
    };
};

export type BlueskyHashtagProfile = {
    id: string;
    name: string;
    url: string;
    history: Array<{
        day: string;
        uses: number;
        accounts: number;
    }>;
};

export type BlueskyAnalyticsPayload = {
    profile: BlueskyActor | BlueskyHashtagProfile | null;
    meta: {
        mode: 'account' | 'hashtag' | string;
        target: string;
        resolvedTarget: string;
        pagesRequested: number;
        pagesLoaded: number;
        sampledPosts: number;
    };
    summary: {
        postsCount: number;
        uniqueAuthorsCount: number;
        uniqueLanguagesCount: number;
        postsWithMediaCount: number;
        postsWithLinksCount: number;
        replyPostsCount: number;
        totalReplies: number;
        totalReposts: number;
        totalLikes: number;
        totalQuotes: number;
    };
    timeline: Array<{
        day: string;
        posts: number;
        postsWithMedia: number;
        postsWithLinks: number;
        replies: number;
        reposts: number;
        likes: number;
        quotes: number;
    }>;
    topDomains: Array<{
        domain: string;
        count: number;
    }>;
    topTags: Array<{
        tag: string;
        count: number;
    }>;
    topAuthors: Array<
        BlueskyActor & {
            count: number;
        }
    >;
    topMentions: Array<{
        did: string;
        handle: string;
        displayName: string;
        url: string;
        count: number;
    }>;
    topLanguages: Array<{
        language: string;
        count: number;
    }>;
    topPosts: BlueskyPost[];
};
