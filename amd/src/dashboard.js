// This file is part of Moodle - https://moodle.org/

/**
 * Teacher dashboard: charts (Chart.js shipped with Moodle), animated figures,
 * section navigation and student table.
 *
 * @module     report_coursedash/dashboard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
/** True while preparing a print: no animation. */
let printing = false;
const still = () => reduced || printing;
const lang = document.documentElement.lang || undefined;

/** @type {Promise|null} Chart.js loaded once, on demand. */
let chartLib = null;
const loadChart = () => {
    if (!chartLib) {
        chartLib = import('core/chartjs').then((m) => (m && m.default) ? m.default : m);
    }
    return chartLib;
};

const formatNumber = (value, decimals) => new Intl.NumberFormat(lang, {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
    numberingSystem: 'latn',
}).format(value);

/**
 * Draws one chart from its JSON description.
 *
 * @param {HTMLCanvasElement} canvas
 */
const drawChart = (canvas) => {
    let spec;
    try {
        spec = JSON.parse(canvas.dataset.cdChart);
    } catch (e) {
        return;
    }
    loadChart().then((Chart) => {
        const horizontal = !!spec.horizontal;
        const valueAxis = horizontal ? 'x' : 'y';
        const catAxis = horizontal ? 'y' : 'x';
        const text = getComputedStyle(canvas).color;
        const grid = 'rgba(127, 127, 127, 0.15)';
        Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;

        const paint = (color) => (context) => (Array.isArray(color) ? color[context.dataIndex] : color);

        const datasets = spec.datasets.map((ds) => ({
            label: ds.label,
            data: ds.data,
            backgroundColor: paint(ds.colors || ds.color),
            hoverBackgroundColor: ds.colors || ds.color,
            borderRadius: spec.stacked ? 2 : 4,
            borderSkipped: spec.stacked ? false : 'start',
            maxBarThickness: horizontal ? 26 : 56,
        }));

        canvas.dataset.cdDrawn = '1';
        return new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {labels: spec.labels, datasets},
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                animation: still() ? false : {
                    duration: 900,
                    easing: 'easeOutQuart',
                    delay: (c) => (c.type === 'data' && c.mode === 'default') ? c.dataIndex * 70 + c.datasetIndex * 120 : 0,
                },
                plugins: {
                    legend: {
                        display: datasets.length > 1,
                        position: 'bottom',
                        labels: {usePointStyle: true, pointStyle: 'rectRounded', padding: 18, color: text},
                    },
                    tooltip: {
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: (c) => ` ${c.dataset.label} : ${formatNumber(c.parsed[valueAxis], 0)}${spec.percent ? ' %' : ''}`,
                        },
                    },
                },
                scales: {
                    [valueAxis]: {
                        beginAtZero: true,
                        stacked: !!spec.stacked,
                        max: spec.percent ? 100 : (spec.max || undefined),
                        grid: {color: grid},
                        border: {display: false},
                        ticks: {color: text, precision: 0, callback: (v) => spec.percent ? `${v} %` : v},
                    },
                    [catAxis]: {
                        stacked: !!spec.stacked,
                        grid: {display: false},
                        ticks: {color: text, autoSkip: spec.labels.length > 16, maxRotation: horizontal ? 0 : 45},
                    },
                },
            },
        });
    }).catch(() => {
        canvas.parentElement.insertAdjacentHTML('beforeend', '<p class="cd-empty-state">Chart.js indisponible.</p>');
    });
};

/**
 * Counts a figure up to its value.
 *
 * @param {HTMLElement} el
 */
const countUp = (el) => {
    const target = parseFloat(el.dataset.countup);
    if (isNaN(target)) {
        return;
    }
    const decimals = parseInt(el.dataset.decimals || '0', 10);
    const suffix = el.dataset.suffix ? ` ${el.dataset.suffix}` : '';
    if (still()) {
        el.textContent = formatNumber(target, decimals) + suffix;
        return;
    }
    const start = performance.now();
    const step = (now) => {
        const p = Math.min(1, (now - start) / 900);
        el.textContent = formatNumber(target * (1 - Math.pow(1 - p, 3)), decimals) + suffix;
        if (p < 1) {
            requestAnimationFrame(step);
        }
    };
    requestAnimationFrame(step);
};

/**
 * Animates everything inside a section when it becomes visible.
 *
 * @param {HTMLElement} section
 */
const reveal = (section) => {
    if (section.dataset.revealed) {
        return;
    }
    section.dataset.revealed = '1';
    section.querySelectorAll('[data-countup]').forEach(countUp);
    section.querySelectorAll('[data-width]').forEach((bar) => {
        bar.style.width = `${bar.dataset.width}%`;
    });
    section.querySelectorAll('canvas[data-cd-chart]').forEach(drawChart);
};

const initSections = (root) => {
    const sections = Array.from(root.querySelectorAll('.cd-section'));
    // Bars start empty and grow on reveal.
    root.querySelectorAll('[data-width]').forEach((bar) => {
        bar.style.width = reduced ? `${bar.dataset.width}%` : '0';
    });
    if (!('IntersectionObserver' in window)) {
        sections.forEach(reveal);
        return;
    }
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                observer.unobserve(entry.target);
                // Next frame so that the width transition runs.
                requestAnimationFrame(() => reveal(entry.target));
            }
        });
    }, {threshold: 0.1});
    sections.forEach((s) => observer.observe(s));

    // Navigation: smooth scroll + highlight of the current section.
    const links = Array.from(root.querySelectorAll('.cd-nav-link'));
    links.forEach((link) => {
        link.addEventListener('click', (e) => {
            const target = root.querySelector(link.getAttribute('href'));
            if (target) {
                e.preventDefault();
                target.scrollIntoView({behavior: reduced ? 'auto' : 'smooth', block: 'start'});
            }
        });
    });
    const spy = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                links.forEach((l) => {
                    const current = l.getAttribute('href') === `#${entry.target.id}`;
                    l.classList.toggle('active', current);
                    l.classList.toggle('is-active', current);
                    if (current) {
                        l.setAttribute('aria-current', 'true');
                    } else {
                        l.removeAttribute('aria-current');
                    }
                });
                const active = links.find((l) => l.classList.contains('is-active'));
                if (active) {
                    active.scrollIntoView({block: 'nearest', inline: 'nearest'});
                }
            }
        });
    }, {rootMargin: '-140px 0px -55% 0px'});
    sections.forEach((s) => spy.observe(s));
};

const normalise = (text) => (text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

const initTable = (root) => {
    const table = root.querySelector('.cd-table');
    if (!table) {
        return;
    }
    const tbody = table.querySelector('tbody');
    let rows = Array.from(tbody.rows);
    const search = root.querySelector('.cd-search');
    const empty = root.querySelector('.cd-empty');
    const pages = root.querySelector('.cd-pages');
    const perpageSelect = root.querySelector('[data-cd-perpage]');
    const checkPage = root.querySelector('[data-cd-check-page]');
    const compose = root.querySelector('[data-cd-compose]');
    const selected = new Set();
    let filter = 'all';
    let page = 0;
    let perpage = perpageSelect ? parseInt(perpageSelect.value, 10) : 25;
    let filtered = rows;

    const fill = (template, values) => Object.keys(values).reduce((t, k) => t.split('%' + k + '%').join(values[k]), template);
    const boxOf = (row) => row.querySelector('[data-cd-check]');

    const matches = (row) => {
        const term = normalise(search ? search.value : '');
        let show = normalise(row.dataset.name).includes(term);
        if (filter === 'risk') {
            show = show && parseInt(row.dataset.risk, 10) > 0;
        } else if (filter === 'inactive') {
            show = show && row.dataset.inactive === '1';
        }
        return show;
    };

    // Recipients: the ticked students, or every student of the current filter.
    const updateCompose = () => {
        if (!compose) {
            return;
        }
        const all = compose.querySelector('[data-cd-applyall]');
        const label = compose.querySelector('[data-cd-applyall-label]');
        label.textContent = fill(label.dataset.template, {n: filtered.length});
        const n = all.checked ? filtered.length : selected.size;
        const count = compose.querySelector('[data-cd-selected-count]');
        count.textContent = n === 0 ? compose.dataset.none : (n === 1 ? compose.dataset.countOne : fill(compose.dataset.countMany, {n: n}));
    };

    const updateChecks = () => {
        const visible = filtered.slice(page * perpage, (page + 1) * perpage);
        rows.forEach((row) => {
            const box = boxOf(row);
            if (box) {
                box.checked = selected.has(row.dataset.userid);
            }
        });
        if (checkPage) {
            const ticked = visible.filter((r) => selected.has(r.dataset.userid)).length;
            checkPage.checked = visible.length > 0 && ticked === visible.length;
            checkPage.indeterminate = ticked > 0 && ticked < visible.length;
        }
        updateCompose();
    };

    const render = () => {
        filtered = rows.filter(matches);
        const total = filtered.length;
        const count = Math.max(1, Math.ceil(total / perpage));
        page = Math.min(page, count - 1);
        const first = page * perpage;
        const shown = new Set(filtered.slice(first, first + perpage));
        rows.forEach((row) => {
            row.hidden = !shown.has(row);
        });
        if (empty) {
            empty.hidden = total > 0;
        }
        if (pages) {
            pages.querySelector('.cd-pages-info').textContent = total
                ? fill(pages.dataset.info, {a: first + 1, b: Math.min(first + perpage, total), n: total})
                : '';
            pages.querySelector('.cd-pages-num').textContent = fill(pages.dataset.page, {p: page + 1, t: count});
            pages.querySelector('[data-cd-page="prev"]').disabled = page === 0;
            pages.querySelector('[data-cd-page="next"]').disabled = page >= count - 1;
            pages.hidden = total === 0;
        }
        updateChecks();
    };

    if (search) {
        search.addEventListener('input', () => {
            page = 0;
            render();
        });
    }
    root.querySelectorAll('[data-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            filter = button.dataset.filter;
            root.querySelectorAll('[data-filter]').forEach((b) => {
                b.classList.toggle('active', b === button);
                b.setAttribute('aria-pressed', b === button ? 'true' : 'false');
            });
            page = 0;
            render();
        });
    });
    if (perpageSelect) {
        perpageSelect.addEventListener('change', () => {
            perpage = parseInt(perpageSelect.value, 10);
            page = 0;
            render();
        });
    }
    if (pages) {
        pages.querySelector('[data-cd-page="prev"]').addEventListener('click', () => {
            page--;
            render();
        });
        pages.querySelector('[data-cd-page="next"]').addEventListener('click', () => {
            page++;
            render();
        });
    }

    // Selection.
    tbody.addEventListener('change', (e) => {
        const box = e.target.closest('[data-cd-check]');
        if (!box) {
            return;
        }
        if (box.checked) {
            selected.add(box.value);
        } else {
            selected.delete(box.value);
        }
        updateChecks();
    });
    if (checkPage) {
        checkPage.addEventListener('change', () => {
            filtered.slice(page * perpage, (page + 1) * perpage).forEach((row) => {
                if (checkPage.checked) {
                    selected.add(row.dataset.userid);
                } else {
                    selected.delete(row.dataset.userid);
                }
            });
            updateChecks();
        });
    }

    // Sorting.
    const headers = Array.from(table.querySelectorAll('thead th'));
    headers.forEach((th, index) => {
        if (!th.dataset.sort) {
            return;
        }
        th.tabIndex = 0;
        const sort = () => {
            const ascending = th.getAttribute('aria-sort') !== 'ascending';
            headers.forEach((h) => h.removeAttribute('aria-sort'));
            th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
            const numeric = th.dataset.sort === 'num';
            const value = (row) => row.cells[index].dataset.value || '';
            rows.sort((a, b) => {
                const result = numeric
                    ? parseFloat(value(a) || 0) - parseFloat(value(b) || 0)
                    : value(a).localeCompare(value(b), undefined, {sensitivity: 'base'});
                return ascending ? result : -result;
            });
            rows.forEach((row) => tbody.appendChild(row));
            page = 0;
            render();
        };
        th.addEventListener('click', sort);
        th.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                sort();
            }
        });
    });

    // Write to one student (table or "Students to follow"): same composer, on this page.
    root.querySelectorAll('[data-cd-write]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!compose) {
                window.location.href = button.dataset.href;
                return;
            }
            selected.clear();
            selected.add(button.dataset.cdWrite);
            compose.querySelector('[data-cd-applyall]').checked = false;
            updateChecks();
            compose.scrollIntoView({behavior: reduced ? 'auto' : 'smooth', block: 'center'});
            compose.querySelector('[name="subject"]').focus({preventScroll: true});
        });
    });

    if (compose) {
        compose.querySelector('[data-cd-applyall]').addEventListener('change', updateCompose);
        compose.querySelector('[data-cd-clear]').addEventListener('click', () => {
            selected.clear();
            compose.querySelector('[data-cd-applyall]').checked = false;
            updateChecks();
        });
        compose.addEventListener('submit', (e) => {
            const all = compose.querySelector('[data-cd-applyall]').checked;
            const ids = all ? filtered.map((r) => r.dataset.userid) : Array.from(selected);
            if (!ids.length) {
                e.preventDefault();
                // eslint-disable-next-line no-alert
                window.alert(compose.dataset.none);
                return;
            }
            // eslint-disable-next-line no-alert
            if (!window.confirm(fill(compose.dataset.confirm, {n: ids.length}))) {
                e.preventDefault();
                return;
            }
            const holder = compose.querySelector('[data-cd-recipients]');
            holder.innerHTML = '';
            ids.forEach((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'userids[]';
                input.value = id;
                holder.appendChild(input);
            });
            compose.querySelectorAll('button[type="submit"]').forEach((b) => {
                b.disabled = true;
            });
        });
    }

    render();
};

/**
 * Waits until every chart of the page has been drawn.
 *
 * @param {HTMLElement} root
 * @returns {Promise}
 */
const chartsReady = (root) => new Promise((resolve) => {
    const deadline = Date.now() + 4000;
    const check = () => {
        const canvases = Array.from(root.querySelectorAll('canvas[data-cd-chart]'));
        const done = canvases.every((c) => c.width > 0 && c.dataset.cdDrawn);
        if (done || Date.now() > deadline) {
            resolve();
        } else {
            setTimeout(check, 100);
        }
    };
    check();
});

/**
 * Prints only the report: a copy of it, with the charts turned into images,
 * is placed in an invisible frame with the page styles, then printed.
 *
 * @param {HTMLElement} root
 */
const printReport = (root) => {
    printing = true;
    root.querySelectorAll('.cd-section').forEach(reveal);
    loadChart().catch(() => null).then(() => chartsReady(root)).then(() => {
        const copy = root.cloneNode(true);
        copy.removeAttribute('id');
        const originals = root.querySelectorAll('canvas');
        copy.querySelectorAll('canvas').forEach((canvas, i) => {
            const img = document.createElement('img');
            try {
                img.src = originals[i].toDataURL('image/png');
            } catch (e) {
                return;
            }
            img.alt = originals[i].getAttribute('aria-label') || '';
            img.className = 'cd-chart-img';
            canvas.replaceWith(img);
        });
        copy.querySelectorAll('.cd-toolbar, .cd-nav, .cd-table-tools, .cd-dialog, .cd-reward-btn, .cd-rewards-link,'
            + ' .cd-empty, .cd-table th:last-child, .cd-table td:last-child, .cd-check, .cd-pages, .cd-compose, .cd-msg-dialog, script')
            .forEach((el) => el.remove());
        copy.querySelectorAll('[hidden]').forEach((el) => el.removeAttribute('hidden'));
        copy.querySelectorAll('[data-countup]').forEach((el, i) => {
            const source = root.querySelectorAll('[data-countup]')[i];
            countUp(source);
            el.textContent = source.textContent;
        });

        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
        document.body.appendChild(frame);
        const styles = Array.from(document.querySelectorAll('link[rel="stylesheet"], style')).map((n) => n.outerHTML).join('');
        const doc = frame.contentDocument;
        frame.onload = () => {
            setTimeout(() => {
                frame.contentWindow.focus();
                frame.contentWindow.print();
                printing = false;
                setTimeout(() => frame.remove(), 2000);
            }, 300);
        };
        doc.open();
        doc.write('<!DOCTYPE html><html lang="' + (document.documentElement.lang || '') + '" dir="'
            + (document.documentElement.dir || 'ltr') + '"><head><meta charset="utf-8"><title>'
            + document.title.replace(/</g, '&lt;') + '</title>' + styles + '</head><body class="cd-print-body">'
            + '<div class="cd-print-page">' + copy.outerHTML + '</div></body></html>');
        doc.close();
    });
};

/**
 * Print button, and a fallback for the browser's own print command (Ctrl+P).
 *
 * @param {HTMLElement} root
 */
const initPrint = (root) => {
    window.addEventListener('beforeprint', () => {
        printing = true;
        root.querySelectorAll('.cd-section').forEach(reveal);
    });
    window.addEventListener('afterprint', () => {
        printing = false;
    });
    const button = root.querySelector('[data-action="cd-print"]');
    if (button) {
        button.addEventListener('click', () => printReport(root));
    }
};

/**
 * Period menu: a choice reloads the page, "custom dates" shows the two dates first.
 *
 * @param {HTMLElement} root
 */
const initPeriod = (root) => {
    const form = root.querySelector('[data-cd-period-form]');
    if (!form) {
        return;
    }
    const select = form.querySelector('[data-cd-period]');
    const custom = form.querySelector('[data-cd-custom]');
    select.addEventListener('change', () => {
        if (select.value === 'custom') {
            custom.hidden = false;
            const first = custom.querySelector('input[type="date"]');
            if (first) {
                first.focus();
            }
        } else {
            custom.hidden = true;
            form.submit();
        }
    });
};

/**
 * "Reward" buttons open a small window: title, image (optional), message.
 *
 * @param {HTMLElement} root
 */
const initRewards = (root) => {
    const dialog = root.querySelector('[data-cd-reward-dialog]');
    if (!dialog) {
        return;
    }
    const form = dialog.querySelector('form');
    const preview = dialog.querySelector('[data-cd-preview]');
    const image = dialog.querySelector('[data-cd-image]');
    const student = dialog.querySelector('[data-cd-student]');
    let objectUrl = null;

    const resetPreview = () => {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
        preview.src = preview.dataset.default;
    };
    const open = () => (typeof dialog.showModal === 'function' ? dialog.showModal() : dialog.setAttribute('open', ''));
    const close = () => (typeof dialog.close === 'function' ? dialog.close() : dialog.removeAttribute('open'));

    root.querySelectorAll('[data-cd-reward]').forEach((button) => {
        button.addEventListener('click', () => {
            form.reset();
            resetPreview();
            form.querySelector('[name="userid"]').value = button.dataset.userid;
            form.querySelector('[name="title"]').value = button.dataset.title || '';
            student.textContent = dialog.dataset.for.replace('%student%', button.dataset.student);
            open();
            form.querySelector('[name="title"]').select();
        });
    });
    image.addEventListener('change', () => {
        resetPreview();
        if (image.files && image.files[0]) {
            objectUrl = URL.createObjectURL(image.files[0]);
            preview.src = objectUrl;
        }
    });
    dialog.querySelector('[data-cd-close]').addEventListener('click', close);
    dialog.addEventListener('click', (e) => {
        // A click on the dark background closes the window.
        if (e.target === dialog) {
            close();
        }
    });
    form.addEventListener('submit', () => {
        form.querySelectorAll('button[type="submit"]').forEach((b) => {
            b.disabled = true;
        });
    });
};

/**
 * Links that need a confirmation (delete a reward).
 *
 * @param {HTMLElement} root
 */
const initConfirmLinks = (root) => {
    root.querySelectorAll('[data-cd-confirm-link]').forEach((link) => {
        link.addEventListener('click', (e) => {
            // eslint-disable-next-line no-alert
            if (!window.confirm(link.dataset.cdConfirmLink)) {
                e.preventDefault();
            }
        });
    });
};

/**
 * "Messages" column: the window listing the messages sent to one student.
 *
 * @param {HTMLElement} root
 */
const initMessageHistory = (root) => {
    const dialog = root.querySelector('[data-cd-msg-dialog]');
    if (!dialog) {
        return;
    }
    const heading = dialog.querySelector('h4');
    const list = dialog.querySelector('.cd-msg-list');
    const close = () => (typeof dialog.close === 'function' ? dialog.close() : dialog.removeAttribute('open'));
    const el = (tag, cls, text) => {
        const node = document.createElement(tag);
        if (cls) {
            node.className = cls;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    };
    root.addEventListener('click', (e) => {
        const button = e.target.closest('[data-cd-msglist]');
        if (!button) {
            return;
        }
        let items = [];
        try {
            items = JSON.parse(button.dataset.cdMsglist);
        } catch (err) {
            return;
        }
        heading.textContent = dialog.dataset.title.replace('%student%', button.dataset.student);
        list.innerHTML = '';
        items.forEach((item) => {
            const li = el('li', 'cd-msg-item');
            const head = el('div', 'cd-msg-head');
            head.appendChild(el('span', 'cd-msg-date', item.date));
            head.appendChild(el('span', 'cd-msg-state cd-msg-' + item.state, item.label));
            li.appendChild(head);
            li.appendChild(el('strong', 'cd-msg-subject', item.subject || dialog.dataset.nosubject));
            li.appendChild(el('p', 'cd-msg-body', item.message));
            if (item.sender) {
                li.appendChild(el('small', 'cd-msg-from', dialog.dataset.from.replace('%sender%', item.sender)));
            }
            list.appendChild(li);
        });
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    });
    dialog.querySelector('[data-cd-msg-close]').addEventListener('click', close);
    dialog.addEventListener('click', (e) => {
        if (e.target === dialog) {
            close();
        }
    });
};

export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root) {
        return;
    }
    initTable(root);
    initMessageHistory(root);
    initSections(root);
    initPrint(root);
    initPeriod(root);
    initRewards(root);
    initConfirmLinks(root);
};
