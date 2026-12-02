import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import typography from '@tailwindcss/typography';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter Variable', ...defaultTheme.fontFamily.sans],
                display: ['Space Grotesk Variable', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                editorial: {
                    canvas: 'var(--editorial-canvas)',
                    surface: 'var(--editorial-surface)',
                    elevated: 'var(--editorial-elevated)',
                    accent: 'var(--editorial-accent)',
                    heading: 'var(--editorial-heading)',
                    body: 'var(--editorial-body)',
                    muted: 'var(--editorial-muted)',
                    border: 'var(--editorial-border)',
                    'accent-strong': 'var(--editorial-accent-strong)',
                    'accent-strong-hover': 'var(--editorial-accent-strong-hover)',
                    danger: 'var(--editorial-danger)',
                    success: 'var(--editorial-success)',
                },
            },
        },
    },

    plugins: [forms, typography],
};
