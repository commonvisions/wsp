const publisherTable = $('#contentpublisher');
let publisherChangeFilter = 'off';
let publisherMode = 'both';
const publisherLanguageMenu = $('#publisher-language-menu');
const publisherLanguageCheckboxes = publisherLanguageMenu.find('.publisher-language-checkbox');
const publisherLanguageButtons = publisherLanguageMenu.find('[data-table-language]');
const publisherLanguageError = $('#publisher-language-error');
let publisherTableLanguage = publisherLanguageMenu.attr('data-language');
let publisherTableRequest;
const publisherSelectAll = document.getElementById('checkallitem');
const publisherSelection = new Set();

$.fn.dataTable.ext.search.push((settings, _searchValues, _index, page) => {
    if ((settings.table ?? settings.nTable) !== publisherTable[0]) {
        return true;
    }

    switch (publisherChangeFilter) {
        case 'changed':
            return page.structureChanged || page.contentChanged;
        case 'structure':
            return page.structureChanged;
        case 'content':
            return page.contentChanged;
        default:
            return true;
    }
});

const publisherDateFormat = new Intl.DateTimeFormat('de-DE', {
    dateStyle: 'short',
    timeStyle: 'short'
});

function publisherOptionsButton(name, label, options, onSelect) {
    return {
        extend: 'collection',
        name,
        text: label + options[0][1],
        autoClose: true,
        buttons: options.map(([value, text]) => ({
            text,
            action: function (_event, table) {
                onSelect(value, table);
                table.button(name + ':name').text(label + text);
            }
        }))
    };
}

const publisherButtons = [publisherOptionsButton('publisher-filter', 'Filter: ', [
    ['off', 'Aus'],
    ['changed', 'Änderungen'],
    ['content', 'Änderungen Inhalt'],
    ['structure', 'Änderungen Struktur']
], (value, table) => {
    publisherChangeFilter = value;
    table.draw();
})];

if (publisherLanguageMenu.length) {
    publisherButtons.push({
        name: 'publisher-language',
        text: 'Sprache (' + publisherLanguageCheckboxes.filter(':checked').length + ')',
        dropIcon: true,
        attr: { id: 'publisher-language-toggle', 'aria-haspopup': 'dialog', 'aria-expanded': 'false' },
        action: function (_event, table) {
            const button = table.button('publisher-language:name');
            const isOpen = document.getElementById('publisher-language-toggle').getAttribute('aria-expanded') === 'true';
            button.popover(isOpen ? false : publisherLanguageMenu[0], { fade: 0 });
            if (!isOpen) {
                publisherLanguageButtons.filter('.active').trigger('focus');
            }
        }
    });
}

if (publisherSelectAll) {
    publisherButtons.push(publisherOptionsButton('publisher-mode', 'Veröffentlichen: ', [
        ['both', 'Inhalte + Struktur'],
        ['content', 'Nur Inhalte'],
        ['structure', 'Nur Struktur']
    ], value => {
        publisherMode = value;
    }));
}

const publisherDataTable = publisherTable.DataTable({
    order: [],
    paging: false,
    lengthChange: false,
    layout: {
        topStart: { buttons: publisherButtons },
        topEnd: null,
        bottomEnd: null
    },
    processing: true,
    language: { url: './assets/js/datatables.de-DE.json' },
    ajax: function (_request, callback) {
        publisherTableRequest?.abort();
        $('#publisher-load-error').prop('hidden', true);
        const request = { format: 'datatable' };
        if (publisherTableLanguage) {
            request.language = publisherTableLanguage;
        }
        publisherTableRequest = $.post('api/ajax.showpublisher.php', request, null, 'json')
            .done(result => callback(result))
            .fail((_xhr, status) => {
                if (status !== 'abort') {
                    $('#publisher-load-error').prop('hidden', false);
                    callback({ data: [] });
                }
            });
    },
    columns: [
        {
            data: null,
            orderable: false,
            searchable: false,
            defaultContent: '',
            render: () => '',
            createdCell: function (cell, _value, page) {
                if (!page.selectable) {
                    cell.textContent = page.queued ? 'In Warteschlange' : '';
                    return;
                }
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.className = 'publisher-page-selection';
                checkbox.value = page.id;
                checkbox.setAttribute('aria-label', page.name + ' zur Veröffentlichung auswählen');
                cell.append(checkbox);
            }
        },
        { data: 'name', render: $.fn.dataTable.render.text() },
        { data: 'path', className: 'text-break', render: $.fn.dataTable.render.text() },
        {
            data: null,
            render: function (_value, _type, page) {
                if (page.structureChanged && page.contentChanged) {
                    return 'Struktur und Inhalt';
                }
                if (page.structureChanged) {
                    return 'Nur Struktur';
                }
                return page.contentChanged ? 'Nur Inhalt' : 'Unverändert';
            }
        },
        {
            data: 'lastPublished',
            className: 'text-nowrap',
            render: function (timestamp, type) {
                if (type !== 'display' && type !== 'filter') {
                    return timestamp;
                }
                return timestamp > 0 ? publisherDateFormat.format(timestamp * 1000) : 'Noch nie';
            }
        },
        {
            data: null,
            orderable: false,
            searchable: false,
            defaultContent: '',
            render: () => '',
            createdCell: function (cell, _value, page) {
                if (!page.preview) {
                    return;
                }
                const link = document.createElement('a');
                link.href = page.preview;
                link.target = '_blank';
                link.rel = 'noopener';
                link.className = 'btn btn-sm btn-outline-secondary';
                link.textContent = 'Vorschau';
                link.setAttribute('aria-label', 'Vorschau für ' + page.name);
                cell.append(link);
            }
        }
    ]
});

function filteredPublisherPages() {
    return publisherDataTable.rows({ search: 'applied' }).data().toArray().filter(page => page.selectable);
}

function updatePublisherSelection() {
    publisherTable.find('.publisher-page-selection').each(function () {
        this.checked = publisherSelection.has(this.value);
    });

    if (publisherSelectAll) {
        const pages = filteredPublisherPages();
        const selectedCount = pages.filter(page => publisherSelection.has(String(page.id))).length;
        publisherSelectAll.checked = pages.length > 0 && selectedCount === pages.length;
        publisherSelectAll.indeterminate = selectedCount > 0 && selectedCount < pages.length;
        publisherSelectAll.disabled = pages.length === 0;
    }
}

publisherTable.on('draw.dt', updatePublisherSelection);

publisherLanguageButtons.on('click', function () {
    publisherDataTable.button('publisher-language:name').popover(false, { fade: 0 });
    document.getElementById('publisher-language-toggle').focus();
    if (publisherTableLanguage === this.dataset.tableLanguage) {
        return;
    }
    publisherTableLanguage = this.dataset.tableLanguage;
    publisherLanguageButtons.removeClass('active').attr('aria-pressed', 'false');
    $(this).addClass('active').attr('aria-pressed', 'true');
    publisherDataTable.ajax.reload(null, false);
});

publisherLanguageCheckboxes.on('change', function () {
    const checkedCount = publisherLanguageCheckboxes.filter(':checked').length;
    publisherDataTable.button('publisher-language:name').text('Sprache (' + checkedCount + ')');
    if (checkedCount > 0) {
        publisherLanguageError.prop('hidden', true);
    }
});

publisherTable.on('change', '.publisher-page-selection', function () {
    if (this.checked) {
        publisherSelection.add(this.value);
    } else {
        publisherSelection.delete(this.value);
    }
    updatePublisherSelection();
});

if (publisherSelectAll) {
    publisherSelectAll.addEventListener('change', function () {
        for (const page of filteredPublisherPages()) {
            const id = String(page.id);
            if (this.checked) {
                publisherSelection.add(id);
            } else {
                publisherSelection.delete(id);
            }
        }
        updatePublisherSelection();
    });
}

$('#publisher-clear-selection').on('click', () => {
    publisherSelection.clear();
    updatePublisherSelection();
});

document.getElementById('itempublish').addEventListener('submit', event => {
    if (publisherSelection.size === 0) {
        event.preventDefault();
        return;
    }
    if (publisherLanguageCheckboxes.length && !publisherLanguageCheckboxes.filter(':checked').length) {
        event.preventDefault();
        publisherLanguageError.prop('hidden', false);
        document.getElementById('publisher-language-toggle').focus();
        return;
    }
    document.getElementById('publishsubs').value = event.submitter?.dataset.publishSubs ?? '0';
    const fields = document.getElementById('publisher-selection-fields');
    fields.replaceChildren();
    const operations = { both: ['structure', 'force'], content: ['force'], structure: ['structure'] };
    const selectedLanguages = publisherLanguageCheckboxes.filter(':checked').map(function () {
        return this.value;
    }).get();
    for (const [name, values] of [
        ['op[]', operations[publisherMode]],
        ['publishitem[]', publisherSelection],
        ['publishlang[]', selectedLanguages]
    ]) {
        for (const value of values) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            fields.append(input);
        }
    }
});
