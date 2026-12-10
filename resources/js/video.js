// Video links. Only YouTube links are shown inside the app (through the privacy-friendly
// youtube-nocookie.com player). Any other https link is offered as an "Open video" link.

const YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];
const ID = /^[A-Za-z0-9_-]{11}$/;

/** The 11-character video id from a YouTube link, or null if it is not (a valid) YouTube link. */
export function youtubeId(url) {
    let u;

    try {
        u = new URL(url);
    } catch {
        return null;
    }

    if (u.protocol !== 'https:') return null;

    let id = null;

    if (u.hostname === 'youtu.be') {
        id = u.pathname.split('/')[1];
    } else if (YOUTUBE_HOSTS.includes(u.hostname)) {
        id = u.searchParams.get('v');

        if (!id) {
            const [, kind, rest] = u.pathname.split('/');
            if (['shorts', 'embed', 'live', 'v'].includes(kind)) id = rest;
        }
    }

    return id && ID.test(id) ? id : null;
}

/** A YouTube search for any query (the machine guide builds its own, e.g. "lat pulldown proper form"). */
export const youtubeQueryUrl = (query) => `https://www.youtube.com/results?search_query=${encodeURIComponent(query)}`;

/** A YouTube search for the exercise: always available, no video has to be stored by us. */
export const youtubeSearchUrl = (name) => `https://www.youtube.com/results?search_query=${encodeURIComponent(`how to do ${name} exercise proper form`)}`;
