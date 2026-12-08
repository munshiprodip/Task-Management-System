import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/Livewire/**/*.php',
        './app/Enums/**/*.php',
    ],
    theme: {
        extend: {
            colors: {
                forest: {
                    DEFAULT: '#244C43',
                    50: '#EEF3F1',
                    100: '#D8E4DF',
                    200: '#B5CCC4',
                    300: '#88AEA2',
                    400: '#5C8A7C',
                    500: '#3B6B5D',
                    600: '#244C43',
                    700: '#1D3E37',
                    800: '#17312B',
                    900: '#122621',
                },
                canvas: {
                    DEFAULT: '#F6F4EE',
                    paper: '#FCFBF7',
                    warm: '#EFECE3',
                    border: '#E2DDD0',
                },
                terracotta: {
                    DEFAULT: '#C4775B',
                    50: '#FAF2EE',
                    100: '#F3DFD6',
                    200: '#E6BFA9',
                    500: '#C4775B',
                    600: '#A95D42',
                    700: '#8C4932',
                },
                sage: {
                    DEFAULT: '#DCE6D8',
                    50: '#F3F7F1',
                    100: '#DCE6D8',
                    200: '#C2D4BC',
                    300: '#9FB997',
                },
                charcoal: {
                    DEFAULT: '#252B29',
                    50: '#F3F4F3',
                    200: '#C7CECB',
                    400: '#828D89',
                    500: '#5D6763',
                    600: '#454D4A',
                    700: '#2F3634',
                    800: '#252B29',
                    900: '#1B201E',
                    950: '#131715',
                },
                gold: {
                    DEFAULT: '#D9B773',
                    50: '#FBF7ED',
                    100: '#F5EBD2',
                    200: '#EAD4A1',
                    500: '#D9B773',
                    600: '#B89249',
                    700: '#8F6F33',
                },
            },
            fontFamily: {
                sans: ['"Plus Jakarta Sans"', 'Inter', '"Noto Sans Bengali"', 'system-ui', ...defaultTheme.fontFamily.sans],
                display: ['"Newsreader"', '"Noto Sans Bengali"', 'Georgia', 'Cambria', 'serif'],
                mono: ['"JetBrains Mono"', '"Noto Sans Bengali"', ...defaultTheme.fontFamily.mono],
            },
            boxShadow: {
                editorial: '0 1px 2px 0 rgba(37, 43, 41, 0.05), 0 4px 16px -4px rgba(37, 43, 41, 0.06)',
                card: '0 1px 3px 0 rgba(37, 43, 41, 0.04)',
            },
        },
    },
    plugins: [forms],
};
