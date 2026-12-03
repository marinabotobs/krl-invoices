import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                // Self-hosted via public/css/obs-base.css (OBS design system).
                sans: ['Commissioner', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // OBS design tokens (keep in sync with public/css/obs-base.css :root).
                obs: {
                    ink: '#101e2e',
                    'ink-2': '#2a3b4e',
                    muted: '#52657a',
                    paper: '#f6f8fb',
                    line: '#dde5ed',
                    'line-2': '#c3cfdc',
                    accent: '#1571b8',
                    'accent-700': '#0f5a96',
                    'accent-soft': '#e7f1fa',
                    'accent-2': '#57abe0',
                    signal: '#0e9488',
                    'signal-soft': '#e3f4f1',
                    charcoal: '#0b1c2e',
                },
            },
        },
    },

    plugins: [forms],
};
