import daisyui from 'daisyui';

/** @type {import('tailwindcss').Config} */
export default {
    content: ['./resources/**/*.blade.php', './resources/**/*.js', './app/Livewire/**/*.php'],

    // Any leftover `dark:` utility follows the daisyUI theme switch
    darkMode: ['class', '[data-theme="dark"]'],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                // Headlines; loaded from Google Fonts in the layout <head>
                display: ['"Bricolage Grotesque"', 'Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            },
        },
    },

    plugins: [daisyui],

    // Neutral paper and ink; sea teal for links and selected state, orange only
    // on the one call-to-action per screen (ink text on it keeps contrast above AA).
    daisyui: {
        logs: false,
        themes: [
            {
                light: {
                    'primary': '#0f766e',
                    'primary-content': '#ffffff',
                    'secondary': '#0369a1',
                    'secondary-content': '#ffffff',
                    'accent': '#fb923c',
                    'accent-content': '#1c1917',
                    'neutral': '#17181b',
                    'neutral-content': '#f5f5f2',
                    'base-100': '#ffffff',
                    'base-200': '#f5f5f2',
                    'base-300': '#e2e1dc',
                    'base-content': '#17181b',
                    'info': '#0284c7',
                    'success': '#15803d',
                    'warning': '#d97706',
                    'error': '#dc2626',
                    '--rounded-box': '1.25rem',
                    '--rounded-btn': '0.75rem',
                },
                // Neutral near-black, no colour tint (a tinted navy read as a template).
                // Lighter = higher: page (base-200) < card (base-100) < border/hover (base-300).
                dark: {
                    // makes native date pickers, selects and scrollbars render dark
                    'color-scheme': 'dark',
                    'primary': '#14b8a6',
                    'primary-content': '#042f2e',
                    'secondary': '#7dd3fc',
                    'secondary-content': '#082f49',
                    'accent': '#fb923c',
                    'accent-content': '#1c1917',
                    'neutral': '#27272a',
                    'neutral-content': '#f4f4f5',
                    'base-100': '#18181b',
                    'base-200': '#0e0e10',
                    'base-300': '#2e2e33',
                    'base-content': '#f4f4f5',
                    'info': '#38bdf8',
                    'success': '#4ade80',
                    'warning': '#fbbf24',
                    'error': '#f87171',
                    '--rounded-box': '1.25rem',
                    '--rounded-btn': '0.75rem',
                },
            },
        ],
    },
};
