(() => {
    const form = document.getElementById('menu-editor');
    const list = form.querySelector('#menu-order');
    const preview = form.querySelector('#menu-preview');
    const shown = row => row.querySelector('[name="shown[]"]');
    const pinned = row => row.querySelector('[name="pinned[]"]')?.checked;
    function update() {
        const pins = form.querySelectorAll('#insight-options input');
        const full = [...pins].filter(input => input.checked).length >= 3;
        pins.forEach(input => { input.disabled = full && !input.checked; });
        const rows = Array.from(list.children);
        for (const row of rows) {
            if (pinned(row)) shown(row).checked = true;
            if (row.draggable) shown(row).disabled = !!pinned(row);
        }
        const visible = rows.filter(row => shown(row).checked);
        const ordered = visible.filter(pinned).concat(visible.filter(row => !pinned(row)));
        preview.replaceChildren(...ordered.slice(0, 5).map(row => {
            const badge = document.createElement('span');
            badge.className = 'badge bg-primary';
            badge.textContent = row.querySelector('a').dataset.mobile;
            return badge;
        }));
    }
    form.addEventListener('change', update);
    form.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const {dir, preset, confirm} = button.dataset;
        if (confirm && !window.confirm(confirm)) event.preventDefault();
        if (preset) {
            for (const row of list.children) {
                const input = shown(row);
                if (!input.disabled) input.checked = preset === 'all' ||
                    ['schedule', 'messages', 'task', 'workflow', 'bulletin'].includes(input.value);
            }
        }
        if (dir) {
            const row = button.closest('li');
            const other = dir === 'up' ? row.previousElementSibling : row.nextElementSibling;
            if (other?.draggable) {
                if (dir === 'up') other.before(row);
                else other.after(row);
                button.focus();
            }
        }
        update();
    });
    let dragged;
    list.addEventListener('dragstart', event => {
        dragged = event.target.closest('li');
        if (!dragged?.draggable) return event.preventDefault();
        event.dataTransfer.setData('text/plain', shown(dragged).value);
    });
    list.addEventListener('dragover', event => {
        if (dragged?.draggable) event.preventDefault();
    });
    list.addEventListener('drop', event => {
        event.preventDefault();
        const target = event.target.closest('li');
        if (!dragged?.draggable || !target?.draggable || dragged === target) return;
        const bounds = target.getBoundingClientRect();
        if (event.clientY < bounds.top + bounds.height / 2) target.before(dragged);
        else target.after(dragged);
        update();
    });
    list.addEventListener('dragend', () => { dragged = null; });
    update();
})();
