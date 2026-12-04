import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

const shades = (name) => Object.fromEntries(
    [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 'base'].map((s) => [s, `rgb(var(--${name}-${s}) / <alpha-value>)`]),
);

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['var(--font-brand)', ...defaultTheme.fontFamily.sans],
            },
            // Per-school colors: CSS variables written by the layouts (App\Support\Branding).
            colors: {
                brand: shades('brand'),
                accent: shades('accent'),
            },
        },
    },

    plugins: [forms],
};
