/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './resources/**/*.blade.php',
    './resources/**/*.js',
    './app/Livewire/**/*.php',
  ],
  theme: {
    screens: {
      xs: '380px',
      sm: '640px',
      md: '768px',
      lg: '1024px',
      xl: '1280px',
    },
    extend: {
      fontFamily: {
        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
      colors: {
        bg: '#f8fafc',
        surface: '#ffffff',
        'surface-soft': '#f1f5f9',
        ink: '#0f172a',
        muted: '#64748b',
        line: 'rgba(15,23,42,0.08)',
        primary: {
          DEFAULT: '#16a34a',
          hover: '#15803d',
        },
        warning: '#f59e0b',
        danger: '#ef4444',
        info: '#2563eb',
        success: '#16a34a',
      },
      borderRadius: {
        sm: '10px',
        md: '14px',
        lg: '16px',
        xl: '20px',
      },
      boxShadow: {
        soft: '0 10px 30px rgba(15, 23, 42, 0.06)',
        card: '0 1px 2px rgba(15, 23, 42, 0.04), 0 4px 12px rgba(15, 23, 42, 0.04)',
      },
      transitionTimingFunction: {
        'out-soft': 'cubic-bezier(0.22, 1, 0.36, 1)',
      },
    },
  },
  plugins: [require('@tailwindcss/forms')],
};
