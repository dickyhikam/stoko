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
        display: ['"Plus Jakarta Sans"', 'Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
      colors: {
        // Token aplikasi toko mengikuti palet landing (hijau tua + lime)
        bg: '#f5f6f2',
        surface: '#ffffff',
        'surface-soft': '#f1f3ec',
        ink: '#0c2629',
        muted: '#64748b',
        line: 'rgba(12,38,41,0.08)',
        primary: {
          DEFAULT: '#0c2629',
          hover: '#123236',
        },
        warning: '#f59e0b',
        danger: '#ef4444',
        info: '#2563eb',
        success: '#16a34a',
        // Palet landing page (hijau tua + lime)
        forest: {
          950: '#071a1c',
          900: '#0c2629',
          800: '#123236',
          700: '#1b4247',
          600: '#275a60',
        },
        zest: {
          DEFAULT: '#cdf065',
          hover: '#bfe24f',
          soft: '#f1fad3',
        },
        canvas: '#f5f6f2',
      },
      // Satu tangga sudut untuk seluruh aplikasi: lencana 6, tombol & isian 8–10, kartu 12, lembar pop-up 16
      borderRadius: {
        sm: '4px',
        md: '6px',
        lg: '8px',
        xl: '10px',
        '2xl': '12px',
        '3xl': '16px',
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
