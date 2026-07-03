function initTheme() {
    const stored = localStorage.getItem('mintbook_theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    const theme = stored || (prefersDark ? 'dark' : 'light');
    document.documentElement.setAttribute('data-theme', theme);
}
function toggleTheme() {
    const current = document.documentElement.getAttribute('data-theme');
    const next = current === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    localStorage.setItem('mintbook_theme', next);
}
initTheme();
document.addEventListener('DOMContentLoaded', () => {
    const btn = document.createElement('button');
    btn.textContent = '🌓 Theme';
    btn.className = 'theme-toggle';
    btn.onclick = toggleTheme;
    document.body.appendChild(btn);
});
