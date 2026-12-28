document.querySelector('[data-menu]')?.addEventListener('click', () => document.getElementById('sidebar').classList.toggle('open'));
document.querySelectorAll('[data-confirm]').forEach((item) => item.addEventListener('submit', (event) => { if (!confirm(item.dataset.confirm)) event.preventDefault(); }));
