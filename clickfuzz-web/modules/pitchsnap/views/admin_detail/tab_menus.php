<?php
// Variables available: $site, $is_published, $menus (array of menu item rows), $pages (array)

$_menu_save_url_primary = admin_url('pitchsnap/menu_save/' . (int)($site->id ?? 0));
$_menu_save_url_footer  = admin_url('pitchsnap/menu_save/' . (int)($site->id ?? 0));
$_menu_import_url       = admin_url('pitchsnap/menu_import_html/' . (int)($site->id ?? 0));

// Build page options for the add-page selector
$_page_options = [];
foreach ($pages as $_p) {
    $_page_options[] = ['id' => (int)$_p->id, 'title' => e($_p->title), 'slug' => e($_p->slug)];
}

// Partition menus by location
$_primary_items = [];
$_footer_items  = [];
foreach ($menus as $_mi) {
    if ($_mi->location === 'primary') { $_primary_items[] = $_mi; }
    else                              { $_footer_items[]  = $_mi; }
}
// Sort by sort_order
usort($_primary_items, fn($a, $b) => ($a->sort_order <=> $b->sort_order) ?: ($a->id <=> $b->id));
usort($_footer_items,  fn($a, $b) => ($a->sort_order <=> $b->sort_order) ?: ($a->id <=> $b->id));

$_csrf_name  = $this->security->get_csrf_token_name();
$_csrf_value = $this->security->get_csrf_hash();

// Build tree structure for display
function _cf_build_menu_tree(array $items) {
    $indexed = [];
    foreach ($items as $i) { $indexed[(int)$i->id] = ['item' => $i, 'children' => []]; }
    $roots = [];
    foreach ($indexed as $id => &$node) {
        $parent_id = (int)($node['item']->parent_id ?? 0);
        if ($parent_id && isset($indexed[$parent_id])) {
            $indexed[$parent_id]['children'][] = &$node;
        } else {
            $roots[] = &$node;
        }
    }
    return $roots;
}

$_primary_tree = _cf_build_menu_tree($_primary_items);
$_footer_tree  = _cf_build_menu_tree($_footer_items);
?>

<div role="tabpanel" class="tab-pane" id="tab-menus">
<?php if (!$is_published): ?>
    <div class="alert alert-info">
        <i class="fa fa-info-circle"></i>
        Menus are available after the site is published.
    </div>
<?php else: ?>

<!-- SortableJS (loaded from CDN for drag-drop support) -->
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>

<style>
.cf-menu-editor { margin-bottom: 30px; }
.cf-menu-location-pills { margin-bottom: 20px; }
.cf-menu-list { list-style: none; padding: 0; margin: 0; }
.cf-menu-list .cf-menu-list { margin-left: 32px; padding-left: 12px; border-left: 2px solid #e0e0e0; margin-top: 4px; }
.cf-menu-item {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 6px;
    cursor: default;
}
.cf-menu-item-header {
    display: flex;
    align-items: center;
    padding: 8px 10px;
    gap: 8px;
}
.cf-menu-drag-handle {
    cursor: grab;
    color: #aaa;
    font-size: 16px;
    flex-shrink: 0;
}
.cf-menu-drag-handle:active { cursor: grabbing; }
.cf-menu-type-badge {
    font-size: 10px;
    padding: 2px 6px;
    border-radius: 3px;
    background: #eee;
    color: #666;
    flex-shrink: 0;
    text-transform: uppercase;
    letter-spacing: .5px;
}
.cf-menu-type-badge.type-page   { background: #d4edda; color: #155724; }
.cf-menu-type-badge.type-custom { background: #d1ecf1; color: #0c5460; }
.cf-menu-type-badge.type-anchor { background: #fff3cd; color: #856404; }
.cf-menu-label-input {
    flex: 1 1 auto;
    border: 1px solid transparent;
    border-radius: 3px;
    padding: 3px 6px;
    font-size: 13px;
    background: transparent;
    min-width: 80px;
}
.cf-menu-label-input:focus { border-color: #66afe9; background: #fff; outline: none; }
.cf-menu-url-input {
    flex: 1.5 1 auto;
    border: 1px solid transparent;
    border-radius: 3px;
    padding: 3px 6px;
    font-size: 12px;
    color: #666;
    background: transparent;
    min-width: 100px;
}
.cf-menu-url-input:focus { border-color: #66afe9; background: #fff; color: #333; outline: none; }
.cf-menu-actions { display: flex; gap: 4px; flex-shrink: 0; align-items: center; }
.cf-menu-item.sortable-ghost { opacity: 0.4; }
.cf-menu-item.sortable-drag  { background: #f0f7ff; box-shadow: 0 3px 8px rgba(0,0,0,.15); }
.cf-menu-add-row { margin-top: 10px; display: flex; gap: 6px; flex-wrap: wrap; }
.cf-menu-save-row { margin-top: 14px; display: flex; align-items: center; gap: 10px; }
.cf-menu-save-status { font-size: 12px; }
.cf-newtab-toggle { cursor: pointer; color: #aaa; font-size: 13px; }
.cf-newtab-toggle.active { color: #337ab7; }
</style>

<div class="cf-menu-editor">
    <!-- Location pills -->
    <ul class="nav nav-pills cf-menu-location-pills" role="tablist">
        <li role="presentation" class="active">
            <a href="#cf-menu-primary" role="tab" data-toggle="tab"><i class="fa fa-bars"></i> Primary Menu</a>
        </li>
        <li role="presentation">
            <a href="#cf-menu-footer" role="tab" data-toggle="tab"><i class="fa fa-minus"></i> Footer Menu</a>
        </li>
    </ul>

    <div class="tab-content">

        <!-- PRIMARY MENU -->
        <div role="tabpanel" class="tab-pane active" id="cf-menu-primary">
            <p class="text-muted" style="font-size:12px;margin-bottom:12px;">
                Drag to reorder. Drag right to nest under a parent item.
                Changes are published when you click <strong>Save Menu</strong>.
            </p>

            <?php if (empty($_primary_items)): ?>
            <div id="cf-primary-empty" class="alert alert-info" style="font-size:12px;">
                <i class="fa fa-info-circle"></i>
                No primary menu items yet.
                <a href="#" onclick="cfMenuImportHtml('primary'); return false;">Import from site HTML</a>
                or add items below.
            </div>
            <?php else: ?>
            <div id="cf-primary-empty" style="display:none;" class="alert alert-info" style="font-size:12px;">
                No items. <a href="#" onclick="cfMenuImportHtml('primary'); return false;">Import from site HTML</a>
            </div>
            <?php endif; ?>

            <ul id="cf-primary-list" class="cf-menu-list" data-location="primary">
                <?php echo _cf_render_menu_items_html($_primary_tree, 'primary'); ?>
            </ul>

            <div class="cf-menu-add-row">
                <button type="button" class="btn btn-default btn-sm" onclick="cfMenuAddItem('primary','page')">
                    <i class="fa fa-file-o"></i> Add Page
                </button>
                <button type="button" class="btn btn-default btn-sm" onclick="cfMenuAddItem('primary','custom')">
                    <i class="fa fa-link"></i> Add Custom Link
                </button>
                <button type="button" class="btn btn-default btn-sm" onclick="cfMenuAddItem('primary','anchor')">
                    <i class="fa fa-anchor"></i> Add Anchor
                </button>
            </div>

            <div class="cf-menu-save-row">
                <button type="button" class="btn btn-primary btn-sm" onclick="cfMenuSave('primary')">
                    <i class="fa fa-save"></i> Save Primary Menu
                </button>
                <span id="cf-primary-save-status" class="cf-menu-save-status"></span>
            </div>
        </div>

        <!-- FOOTER MENU -->
        <div role="tabpanel" class="tab-pane" id="cf-menu-footer">
            <p class="text-muted" style="font-size:12px;margin-bottom:12px;">
                Footer menu items. Drag to reorder.
            </p>

            <?php if (empty($_footer_items)): ?>
            <div id="cf-footer-empty" class="alert alert-info" style="font-size:12px;">
                <i class="fa fa-info-circle"></i>
                No footer menu items yet.
                <a href="#" onclick="cfMenuImportHtml('footer'); return false;">Import from site HTML</a>
                or add items below.
            </div>
            <?php else: ?>
            <div id="cf-footer-empty" style="display:none;" class="alert alert-info" style="font-size:12px;">
                No items. <a href="#" onclick="cfMenuImportHtml('footer'); return false;">Import from site HTML</a>
            </div>
            <?php endif; ?>

            <ul id="cf-footer-list" class="cf-menu-list" data-location="footer">
                <?php echo _cf_render_menu_items_html($_footer_tree, 'footer'); ?>
            </ul>

            <div class="cf-menu-add-row">
                <button type="button" class="btn btn-default btn-sm" onclick="cfMenuAddItem('footer','page')">
                    <i class="fa fa-file-o"></i> Add Page
                </button>
                <button type="button" class="btn btn-default btn-sm" onclick="cfMenuAddItem('footer','custom')">
                    <i class="fa fa-link"></i> Add Custom Link
                </button>
                <button type="button" class="btn btn-default btn-sm" onclick="cfMenuAddItem('footer','anchor')">
                    <i class="fa fa-anchor"></i> Add Anchor
                </button>
            </div>

            <div class="cf-menu-save-row">
                <button type="button" class="btn btn-primary btn-sm" onclick="cfMenuSave('footer')">
                    <i class="fa fa-save"></i> Save Footer Menu
                </button>
                <span id="cf-footer-save-status" class="cf-menu-save-status"></span>
            </div>
        </div>

    </div><!-- /.tab-content -->
</div><!-- /.cf-menu-editor -->

<!-- Add-page modal -->
<div id="cf-menu-page-modal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Add Page to Menu</h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Select Page</label>
                    <select id="cf-menu-page-select" class="form-control input-sm">
                        <option value="">— choose a page —</option>
                        <?php foreach ($_page_options as $_po): ?>
                        <option value="<?php echo (int)$_po['id']; ?>" data-title="<?php echo $_po['title']; ?>">
                            <?php echo $_po['title']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Menu Label <small class="text-muted">(optional, defaults to page name)</small></label>
                    <input type="text" id="cf-menu-page-label" class="form-control input-sm" placeholder="Leave blank to use page name">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default btn-sm" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="cfMenuAddPageConfirm()">Add to Menu</button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {

var CF_SITE_ID    = <?php echo (int)($site->id ?? 0); ?>;
var CF_SAVE_URL   = admin_url + 'pitchsnap/menu_save/'        + CF_SITE_ID;
var CF_IMPORT_URL = admin_url + 'pitchsnap/menu_import_html/' + CF_SITE_ID;
var CF_CSRF_NAME  = '<?php echo $this->security->get_csrf_token_name(); ?>';
var CF_CSRF_VALUE = '<?php echo $this->security->get_csrf_hash(); ?>';
var CF_PAGES      = <?php echo json_encode($_page_options); ?>;
var cfAddTarget   = null; // {location, type}

// ── SortableJS init ──────────────────────────────────────────────────────────

function cfInitSortable(listEl) {
    if (!listEl) return;
    new Sortable(listEl, {
        group: 'cf-menu-' + listEl.dataset.location,
        handle: '.cf-menu-drag-handle',
        animation: 150,
        ghostClass: 'sortable-ghost',
        dragClass: 'sortable-drag',
        fallbackOnBody: true,
        swapThreshold: 0.65,
        onEnd: function() { cfUpdateEmptyState(listEl.dataset.location); },
    });
    // Init nested lists
    listEl.querySelectorAll('.cf-menu-list').forEach(function(nested) {
        if (!nested._sortableInit) {
            nested._sortableInit = true;
            new Sortable(nested, {
                group: 'cf-menu-' + listEl.dataset.location,
                handle: '.cf-menu-drag-handle',
                animation: 150,
                ghostClass: 'sortable-ghost',
                fallbackOnBody: true,
                swapThreshold: 0.65,
            });
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    cfInitSortable(document.getElementById('cf-primary-list'));
    cfInitSortable(document.getElementById('cf-footer-list'));
});

// ── Add items ────────────────────────────────────────────────────────────────

window.cfMenuAddItem = function(location, type) {
    cfAddTarget = {location: location, type: type};
    if (type === 'page') {
        document.getElementById('cf-menu-page-select').value = '';
        document.getElementById('cf-menu-page-label').value  = '';
        $('#cf-menu-page-modal').modal('show');
        return;
    }
    var label = type === 'anchor' ? 'Section Anchor' : 'New Link';
    var url   = type === 'anchor' ? '#section' : 'https://';
    var item  = {
        id: 0, cf_item_id: cfUUID(), type: type, page_id: null,
        label: label, url: url, parent_id: null, parent_cf_id: null,
        sort_order: 999, target_blank: false,
    };
    cfAppendItemToList(location, item);
    cfUpdateEmptyState(location);
};

window.cfMenuAddPageConfirm = function() {
    var sel   = document.getElementById('cf-menu-page-select');
    var pageId = parseInt(sel.value, 10);
    if (!pageId) { alert('Please select a page.'); return; }
    var pageTitle = sel.options[sel.selectedIndex].dataset.title || sel.options[sel.selectedIndex].text;
    var label     = document.getElementById('cf-menu-page-label').value.trim() || pageTitle;
    var item = {
        id: 0, cf_item_id: cfUUID(), type: 'page', page_id: pageId,
        label: label, url: null, parent_id: null, parent_cf_id: null,
        sort_order: 999, target_blank: false,
    };
    $('#cf-menu-page-modal').modal('hide');
    cfAppendItemToList(cfAddTarget.location, item);
    cfUpdateEmptyState(cfAddTarget.location);
};

function cfAppendItemToList(location, item) {
    var list = document.getElementById('cf-' + location + '-list');
    if (!list) return;
    var li = cfMakeItemEl(item);
    list.appendChild(li);
}

function cfMakeItemEl(item) {
    var li = document.createElement('li');
    li.className = 'cf-menu-item';
    li.dataset.cfId       = item.cf_item_id;
    li.dataset.type       = item.type;
    li.dataset.pageId     = item.page_id || '';
    li.dataset.targetBlank = item.target_blank ? '1' : '0';

    var typeBadge = '<span class="cf-menu-type-badge type-' + item.type + '">' + item.type + '</span>';
    var urlField  = (item.type === 'page')
        ? '<span class="text-muted" style="font-size:11px;flex:1.5 1 auto;">page</span>'
        : '<input type="text" class="cf-menu-url-input" placeholder="URL / anchor" value="' + cfEsc(item.url || '') + '">';
    var targetIcon = '<span class="cf-newtab-toggle' + (item.target_blank ? ' active' : '') +
        '" title="Open in new tab" onclick="cfToggleTarget(this)"><i class="fa fa-external-link"></i></span>';

    li.innerHTML =
        '<div class="cf-menu-item-header">' +
        '  <span class="cf-menu-drag-handle"><i class="fa fa-bars"></i></span>' +
        '  ' + typeBadge +
        '  <input type="text" class="cf-menu-label-input" placeholder="Label" value="' + cfEsc(item.label) + '">' +
        '  ' + urlField +
        '  ' + targetIcon +
        '  <button type="button" class="btn btn-danger btn-xs" title="Remove" onclick="cfRemoveItem(this)">' +
        '    <i class="fa fa-trash"></i>' +
        '  </button>' +
        '</div>' +
        '<ul class="cf-menu-list" data-location="' + (li.closest('[data-location]') ? li.closest('[data-location]').dataset.location : '') + '"></ul>';

    // Init nested sortable
    var nested = li.querySelector('.cf-menu-list');
    if (nested) {
        var loc = nested.dataset.location || '';
        new Sortable(nested, {
            group: 'cf-menu-' + loc,
            handle: '.cf-menu-drag-handle',
            animation: 150,
            ghostClass: 'sortable-ghost',
            fallbackOnBody: true,
            swapThreshold: 0.65,
        });
    }
    return li;
}

window.cfToggleTarget = function(el) {
    var li = el.closest('.cf-menu-item');
    var current = li.dataset.targetBlank === '1';
    li.dataset.targetBlank = current ? '0' : '1';
    el.classList.toggle('active', !current);
};

window.cfRemoveItem = function(btn) {
    var li = btn.closest('.cf-menu-item');
    li.remove();
};

// ── Save ─────────────────────────────────────────────────────────────────────

window.cfMenuSave = function(location) {
    var listEl  = document.getElementById('cf-' + location + '-list');
    var statusEl = document.getElementById('cf-' + location + '-save-status');
    if (!listEl) return;

    statusEl.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving…';

    var items = cfCollectItems(listEl, null);

    fetch(CF_SAVE_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF': CF_CSRF_VALUE},
        body: JSON.stringify({location: location, items: items, [CF_CSRF_NAME]: CF_CSRF_VALUE}),
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            var msg = '<span class="text-success"><i class="fa fa-check"></i> Saved</span>';
            if (data.errors && data.errors.length) {
                msg += ' <small class="text-warning">(' + data.errors.join('; ') + ')</small>';
            }
            statusEl.innerHTML = msg;
            setTimeout(function() { statusEl.innerHTML = ''; }, 5000);
        } else {
            statusEl.innerHTML = '<span class="text-danger"><i class="fa fa-times"></i> ' + cfEsc(data.error || 'Save failed') + '</span>';
        }
    })
    .catch(function(e) {
        statusEl.innerHTML = '<span class="text-danger"><i class="fa fa-times"></i> Network error</span>';
    });
};

function cfCollectItems(listEl, parentCfId) {
    var items = [];
    var order = 0;
    listEl.querySelectorAll(':scope > .cf-menu-item').forEach(function(li) {
        var cfId       = li.dataset.cfId || cfUUID();
        var type       = li.dataset.type || 'custom';
        var pageId     = li.dataset.pageId ? parseInt(li.dataset.pageId, 10) : null;
        var labelInput = li.querySelector('.cf-menu-label-input');
        var urlInput   = li.querySelector('.cf-menu-url-input');
        var label      = labelInput ? labelInput.value.trim() : '';
        var url        = urlInput   ? urlInput.value.trim()   : null;
        var targetBlank = li.dataset.targetBlank === '1';

        if (!label) { return; }

        items.push({
            id: 0,
            cf_item_id:   cfId,
            type:         type,
            page_id:      pageId,
            label:        label,
            url:          url,
            parent_cf_id: parentCfId,
            sort_order:   order++,
            target_blank: targetBlank,
        });

        // Collect children from nested list
        var nested = li.querySelector(':scope > .cf-menu-list');
        if (nested) {
            var children = cfCollectItems(nested, cfId);
            items = items.concat(children);
        }
    });
    return items;
}

// ── Import from HTML ─────────────────────────────────────────────────────────

window.cfMenuImportHtml = function(menuLocation) {
    if (!confirm('Import menu items from the site\'s existing HTML navigation? This will only run if the ' + menuLocation + ' menu is empty.')) return;
    fetch(CF_IMPORT_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({location: menuLocation, [CF_CSRF_NAME]: CF_CSRF_VALUE}),
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            alert('Imported ' + data.created + ' item(s). Reloading…');
            window.location.reload();
        } else {
            alert(data.error || 'Import failed.');
        }
    })
    .catch(function() { alert('Network error during import.'); });
};

// ── Helpers ──────────────────────────────────────────────────────────────────

function cfUpdateEmptyState(location) {
    var listEl  = document.getElementById('cf-' + location + '-list');
    var emptyEl = document.getElementById('cf-' + location + '-empty');
    if (!listEl || !emptyEl) return;
    var hasItems = listEl.querySelector(':scope > .cf-menu-item') !== null;
    emptyEl.style.display = hasItems ? 'none' : '';
}

function cfUUID() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
        var r = Math.random() * 16 | 0;
        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
    });
}

function cfEsc(str) {
    if (!str) return '';
    return String(str).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

})();
</script>

<?php endif; ?>
</div><!-- #tab-menus -->

<?php
/**
 * Render the menu item HTML for the tree editor.
 * Used server-side to pre-populate the drag-drop list on page load.
 */
function _cf_render_menu_items_html(array $tree, $location) {
    $out = '';
    foreach ($tree as $node) {
        $mi = $node['item'];
        $cf_id       = htmlspecialchars($mi->cf_item_id, ENT_QUOTES, 'UTF-8');
        $type        = htmlspecialchars($mi->type, ENT_QUOTES, 'UTF-8');
        $page_id     = !empty($mi->page_id) ? (int)$mi->page_id : '';
        $label_val   = htmlspecialchars($mi->label, ENT_QUOTES, 'UTF-8');
        $url_val     = htmlspecialchars($mi->url ?? '', ENT_QUOTES, 'UTF-8');
        $target      = (int)($mi->target_blank ?? 0);
        $target_cls  = $target ? ' active' : '';

        $url_field = ($mi->type === 'page')
            ? '<span class="text-muted" style="font-size:11px;flex:1.5 1 auto;">page</span>'
            : '<input type="text" class="cf-menu-url-input" placeholder="URL / anchor" value="' . $url_val . '">';

        $children_html = '';
        if (!empty($node['children'])) {
            $children_html = '<ul class="cf-menu-list" data-location="' . htmlspecialchars($location, ENT_QUOTES) . '">'
                . _cf_render_menu_items_html($node['children'], $location)
                . '</ul>';
        } else {
            $children_html = '<ul class="cf-menu-list" data-location="' . htmlspecialchars($location, ENT_QUOTES) . '"></ul>';
        }

        $out .= '<li class="cf-menu-item"'
            . ' data-cf-id="' . $cf_id . '"'
            . ' data-type="' . $type . '"'
            . ' data-page-id="' . $page_id . '"'
            . ' data-target-blank="' . $target . '">'
            . '<div class="cf-menu-item-header">'
            . '<span class="cf-menu-drag-handle"><i class="fa fa-bars"></i></span>'
            . '<span class="cf-menu-type-badge type-' . $type . '">' . $type . '</span>'
            . '<input type="text" class="cf-menu-label-input" placeholder="Label" value="' . $label_val . '">'
            . $url_field
            . '<span class="cf-newtab-toggle' . $target_cls . '" title="Open in new tab" onclick="cfToggleTarget(this)">'
            . '<i class="fa fa-external-link"></i></span>'
            . '<button type="button" class="btn btn-danger btn-xs" title="Remove" onclick="cfRemoveItem(this)">'
            . '<i class="fa fa-trash"></i></button>'
            . '</div>'
            . $children_html
            . '</li>';
    }
    return $out;
}
?>
