/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './index.html',
        './src/**/*.{ts,tsx}',
        '../packages/ui/src/**/*.{ts,tsx}',
        '../vendor/zekini/auth/js/src/**/*.{ts,tsx}',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'system-ui', 'sans-serif'],
                mono: ['JetBrains Mono', 'monospace'],
            },
            colors: {
                brand: {
                    navy: '#0F172A',
                    slate: '#1E293B',
                    emerald: '#059669',
                    amber: '#D97706',
                },
            },
        },
    },
    plugins: [],
};
