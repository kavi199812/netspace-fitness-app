import { useEffect, useState } from 'react';

/** True unless the person asked for less motion or is saving data: then we just keep the still background. */
function motionAllowed() {
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return false;
    if (navigator.connection?.saveData) return false;

    return true;
}

/**
 * A looping, silent video behind the whole screen (used on the sign-in page).
 * A tinted layer on top keeps the text readable in both themes. If the video can't play
 * (reduced motion, data saver, error), nothing is drawn and the normal line art shows instead.
 */
export default function VideoBackground({ src }) {
    const [show, setShow] = useState(false);

    useEffect(() => {
        const mq = window.matchMedia?.('(prefers-reduced-motion: reduce)');
        const update = () => setShow(motionAllowed());

        update();
        mq?.addEventListener('change', update);

        return () => mq?.removeEventListener('change', update);
    }, []);

    if (!show) return null;

    return (
        <div aria-hidden="true" className="pointer-events-none fixed inset-0 -z-10 overflow-hidden bg-bg">
            <video
                className="size-full object-cover"
                src={src}
                autoPlay
                muted
                loop
                playsInline
                preload="auto"
                disablePictureInPicture
                onError={() => setShow(false)}
            />
            {/* The page color on top: strong enough for the text, light enough to still see the video. */}
            <div className="absolute inset-0 bg-bg/70" />
            <div className="absolute inset-0 bg-linear-to-b from-bg/40 via-transparent to-bg/60" />
        </div>
    );
}
