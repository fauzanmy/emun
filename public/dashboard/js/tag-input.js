// public/dashboard/js/tag-input.js
//
// Turns <input data-tag-input> (a comma-separated list of tag names) into
// removable chips with suggestions from data-tag-search-url (?q=, returns a
// JSON array of names). The original input becomes hidden and still holds
// the comma-separated value that the form submits, so the field works the
// same with or without this script.

(function () {
    'use strict';

    const SEARCH_DELAY_MS = 200;

    function normalize(name) {
        return name.replace(/\s+/g, ' ').trim();
    }

    function splitNames(text) {
        return text.split(',').map(normalize).filter((name) => name !== '');
    }

    function init(source) {
        const searchUrl = source.dataset.tagSearchUrl;
        const fieldId = source.id;
        const listId = fieldId + '-suggestions';

        const tags = [];
        let suggestions = [];
        let active = -1;
        let timer = null;
        let request = null;

        // Elements.
        const wrapper = document.createElement('div');
        wrapper.className = 'tag-input';

        const chips = document.createElement('ul');
        chips.className = 'tag-input__chips';
        chips.setAttribute('aria-label', 'Selected tags');

        const text = document.createElement('input');
        text.type = 'text';
        text.className = 'tag-input__text';
        text.autocomplete = 'off';
        text.setAttribute('role', 'combobox');
        text.setAttribute('aria-autocomplete', 'list');
        text.setAttribute('aria-expanded', 'false');
        text.setAttribute('aria-controls', listId);

        const describedBy = source.getAttribute('aria-describedby');
        if (describedBy) {
            text.setAttribute('aria-describedby', describedBy);
        }

        const list = document.createElement('ul');
        list.className = 'tag-input__suggestions';
        list.id = listId;
        list.setAttribute('role', 'listbox');
        list.hidden = true;

        // The label points at the visible text box; the original input
        // becomes the hidden value the form submits.
        source.removeAttribute('id');
        source.removeAttribute('aria-describedby');
        source.type = 'hidden';
        text.id = fieldId;

        source.after(wrapper);
        wrapper.append(chips, text, list);

        // Tags.
        function has(name) {
            const lower = name.toLowerCase();
            return tags.some((tag) => tag.toLowerCase() === lower);
        }

        function sync() {
            source.value = tags.join(', ');
        }

        function renderChips() {
            chips.replaceChildren(...tags.map((tag, index) => {
                const item = document.createElement('li');
                item.className = 'tag-input__chip';

                const label = document.createElement('span');
                label.textContent = tag;

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'tag-input__remove';
                remove.textContent = '×';
                remove.setAttribute('aria-label', 'Remove tag ' + tag);
                remove.addEventListener('click', () => {
                    removeAt(index);
                    text.focus();
                });

                item.append(label, remove);
                return item;
            }));
        }

        function add(names) {
            let changed = false;

            names.forEach((name) => {
                if (!has(name)) {
                    tags.push(name);
                    changed = true;
                }
            });

            if (changed) {
                sync();
                renderChips();
            }
        }

        function removeAt(index) {
            tags.splice(index, 1);
            sync();
            renderChips();
        }

        // Adds whatever is typed in the text box.
        function commitText() {
            const names = splitNames(text.value);
            text.value = '';
            closeList();
            add(names);
        }

        // Suggestions.
        function closeList() {
            clearTimeout(timer);
            if (request) {
                request.abort();
                request = null;
            }
            suggestions = [];
            active = -1;
            list.hidden = true;
            list.replaceChildren();
            text.setAttribute('aria-expanded', 'false');
            text.removeAttribute('aria-activedescendant');
        }

        function renderList() {
            list.replaceChildren(...suggestions.map((name, index) => {
                const option = document.createElement('li');
                option.id = listId + '-' + index;
                option.className = 'tag-input__option';
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', String(index === active));
                option.textContent = name;

                // mousedown, not click: runs before the text box loses focus.
                option.addEventListener('mousedown', (event) => {
                    event.preventDefault();
                    choose(index);
                });

                return option;
            }));

            const open = suggestions.length > 0;
            list.hidden = !open;
            text.setAttribute('aria-expanded', String(open));

            if (active >= 0) {
                text.setAttribute('aria-activedescendant', listId + '-' + active);
            } else {
                text.removeAttribute('aria-activedescendant');
            }
        }

        function choose(index) {
            const name = suggestions[index];
            text.value = '';
            closeList();
            add([name]);
            text.focus();
        }

        function search(query) {
            if (request) {
                request.abort();
            }

            request = new AbortController();

            const url = new URL(searchUrl, window.location.href);
            url.searchParams.set('q', query);

            fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: request.signal,
            })
                .then((response) => (response.ok ? response.json() : []))
                .then((names) => {
                    request = null;

                    // Ignore an answer for text that has changed since.
                    if (normalize(text.value) !== query || !Array.isArray(names)) {
                        return;
                    }

                    suggestions = names.filter((name) => typeof name === 'string' && !has(name));
                    active = -1;
                    renderList();
                })
                .catch((error) => {
                    // Aborted or offline: no suggestions, typing still works.
                    if (error.name !== 'AbortError') {
                        closeList();
                    }
                });
        }

        // Events.
        text.addEventListener('input', () => {
            if (text.value.includes(',')) {
                // Typed or pasted a comma: everything before the last one
                // becomes tags, the rest stays in the box.
                const parts = text.value.split(',');
                const rest = parts.pop();
                add(splitNames(parts.join(',')));
                text.value = rest.replace(/^\s+/, '');
            }

            const query = normalize(text.value);

            clearTimeout(timer);

            if (query === '') {
                closeList();
                return;
            }

            timer = setTimeout(() => search(query), SEARCH_DELAY_MS);
        });

        text.addEventListener('keydown', (event) => {
            const open = !list.hidden;

            switch (event.key) {
                case 'ArrowDown':
                    if (open) {
                        event.preventDefault();
                        active = (active + 1) % suggestions.length;
                        renderList();
                    }
                    break;

                case 'ArrowUp':
                    if (open) {
                        event.preventDefault();
                        active = active <= 0 ? suggestions.length - 1 : active - 1;
                        renderList();
                    }
                    break;

                case 'Enter':
                    // Enter adds a tag; it submits the form only when the
                    // box is empty.
                    if (open && active >= 0) {
                        event.preventDefault();
                        choose(active);
                    } else if (normalize(text.value) !== '') {
                        event.preventDefault();
                        commitText();
                    }
                    break;

                case 'Escape':
                    if (open) {
                        event.preventDefault();
                        closeList();
                    }
                    break;

                case 'Backspace':
                    if (text.value === '' && tags.length > 0) {
                        removeAt(tags.length - 1);
                    }
                    break;
            }
        });

        // Leaving the box keeps what was typed instead of dropping it.
        text.addEventListener('blur', commitText);

        if (source.form) {
            source.form.addEventListener('submit', commitText);
        }

        wrapper.addEventListener('click', (event) => {
            if (event.target === wrapper || event.target === chips) {
                text.focus();
            }
        });

        // Start from the field's current value.
        add(splitNames(source.value));
        sync();
    }

    function start() {
        document.querySelectorAll('input[data-tag-input]').forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
