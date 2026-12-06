// before any paint, so a full reload does not flash the default theme (x-theme-switch keeps it in sync);
// a file rather than inline, so the CSP needs no hash for it
try { if (localStorage.theme === 'light') document.documentElement.dataset.theme = 'light'; } catch {}
