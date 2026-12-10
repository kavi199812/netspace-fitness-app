// Decorative flowing lines behind everything (same feel as the studio site's hero).
// Pure SVG, drawn in the current text color at low opacity, so it adapts to both themes.

const bundleA = Array.from({ length: 26 }, (_, i) => `M -60 ${110 + i * 9} C 340 ${30 + i * 14} 820 ${380 + i * 6} 1260 ${570 + i * 4}`);
const bundleB = Array.from({ length: 18 }, (_, i) => `M -60 ${540 + i * 7} C 300 ${380 + i * 10} 720 ${720 + i * 4} 1260 ${430 + i * 12}`);

export default function LinesBackground() {
    return (
        <svg
            aria-hidden="true"
            className="pointer-events-none fixed inset-0 -z-10 h-full w-full text-fg opacity-[0.05] dark:opacity-[0.13]"
            viewBox="0 0 1200 800"
            preserveAspectRatio="xMidYMid slice"
            fill="none"
        >
            {[...bundleA, ...bundleB].map((d, i) => (
                <path key={i} d={d} stroke="currentColor" strokeWidth="1.1" />
            ))}
        </svg>
    );
}
