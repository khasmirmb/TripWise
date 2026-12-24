// Light/dark theme. daisyUI reads data-theme on <html>; each layout <head> sets it inline
// before paint, so this file only wires up the #theme-toggle button and its two icons.
const isDark = () => document.documentElement.dataset.theme === 'dark';

const syncIcons = () => {
    document.getElementById('theme-toggle-dark-icon')?.classList.toggle('hidden', isDark());
    document.getElementById('theme-toggle-light-icon')?.classList.toggle('hidden', !isDark());
};

syncIcons();

document.getElementById('theme-toggle')?.addEventListener('click', () => {
    const theme = isDark() ? 'light' : 'dark';
    document.documentElement.dataset.theme = theme;
    localStorage.setItem('color-theme', theme);
    syncIcons();
});
