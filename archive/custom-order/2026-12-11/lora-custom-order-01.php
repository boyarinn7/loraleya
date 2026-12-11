<?php
/**
 * LORA-CUSTOM-ORDER-01 — test-only guarded installer and rollback.
 * Upload to /test/lora-custom-order-01.php (NOT the production root).
 * All modifications are local to the test theme. No catalog/DB writes.
 */

const LLCO_BASE = 'https://loraleya.ru/test';
const LLCO_BACKUP = 'lora-custom-order-01-backup.php';
const LLCO_PREFIX = "<?php exit; __halt_compiler();\n";
const LLCO_HASHES = [
    'page-individualnyy-zakaz.php' => 'b1fdca6b92b1f4ebaaf8934406fde1ff40c8a9da3bb6881f7d321b7a28a26812',
    'assets/js/custom-order.js' => 'ca7a58f15a46bd3e5fed63e0b7be547ea756d33c05d06cc17b5c2651fab6b619',
    'inc/custom-order-workflow.php' => 'f90e5aea89f7c0123e6c620da9504b166a3facc80234b5c98ea6e3850ca31ecb',
    'functions.php' => '17958ea0144d4fdc28f238834efe5b77bb304d314ca15b4b342bb2f797d3ce54',
    'page-curtains.php' => '27aecf0b54f132dfedee61984f15980283f369ec2817931aae3e7a5ec7a89aa0',
];

function llco_require($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
function llco_replace($source, $old, $new, $label, $expected = 1) {
    $count = substr_count($source, $old);
    llco_require($count === $expected, "Несовпадение контрольного участка {$label}: {$count}, ожидалось {$expected}.");
    return str_replace($old, $new, $source);
}
function llco_catalog_source() {
    return <<<'CODE'
/** LORA-CUSTOM-ORDER-01: read-only projection of the curtains catalog. */
function loraleya_custom_order_curtain_catalog() {
    $definitions = array(
        'velvet' => array('Бархат', array('plain' => 'Однотонный', 'pattern' => 'С рисунком')),
        'jacquard' => array('Жаккард', array('plain' => 'Однотонный', 'pattern' => 'С рисунком')),
        'canvas' => array('Канвас', array('plain' => 'Однотонный')),
        'linen-look' => array('Имитация льна', array('plain' => 'Однотонная')),
        'chenille' => array('Шенилл', array('plain' => 'Однотонный')),
        'tulle' => array('Тюль', array('mesh' => 'Сетка', 'linen-look' => 'Имитация льна', 'embroidered' => 'Набивной тюль с вышивкой', 'colored' => 'Цветной тюль')),
    );
    $page = get_page_by_path('curtains', OBJECT, 'page');
    if (!$page || $page->post_status !== 'publish') return new WP_Error('curtain_catalog_missing', 'Палитра штор временно недоступна.');
    $values = get_post_meta($page->ID, 'lora_curtains_catalog_v2', false);
    if (count($values) !== 1) return new WP_Error('curtain_catalog_missing', 'Палитра штор временно недоступна.');
    $catalog = is_string($values[0]) ? json_decode($values[0], true) : $values[0];
    if (!is_array($catalog) || !isset($catalog['items']) || !is_array($catalog['items'])) return new WP_Error('curtain_catalog_invalid', 'Палитра штор временно недоступна.');
    $out = array();
    foreach ($definitions as $material => $definition) {
        $groups = array();
        foreach ($definition[1] as $variant => $label) {
            $rows = $catalog['items'][$material][$variant] ?? null;
            if (!is_array($rows) || !$rows) return new WP_Error('curtain_catalog_invalid', 'Палитра штор временно недоступна.');
            $shades = array();
            $seen = array();
            foreach ($rows as $row) {
                if (!is_array($row) || !isset($row['name']) || !is_string($row['name'])) return new WP_Error('curtain_catalog_invalid', 'Палитра штор временно недоступна.');
                $name = sanitize_text_field($row['name']);
                if ($name === '' || $name !== $row['name'] || mb_strlen($name) > 120 || isset($seen[$name])) return new WP_Error('curtain_catalog_invalid', 'Палитра штор временно недоступна.');
                $seen[$name] = true;
                $id = isset($row['swatch_id']) && is_scalar($row['swatch_id']) ? absint($row['swatch_id']) : 0;
                $hex = isset($row['hex']) && is_string($row['hex']) ? sanitize_hex_color($row['hex']) : '';
                $shades[] = array('name' => $name, 'swatch' => $id ? (wp_get_attachment_image_url($id, 'thumbnail') ?: '') : '', 'hex' => $hex ?: '');
            }
            $groups[$variant] = array('label' => $label, 'shades' => $shades);
        }
        $out[$material] = array('label' => $definition[0], 'groups' => $groups);
    }
    return $out;
}

function loraleya_custom_order_curtain_fields($raw, $catalog) {
    if (is_wp_error($catalog)) return $catalog;
    foreach (array('curtain_material', 'curtain_variant', 'curtain_shade') as $key) {
        if (!isset($raw[$key]) || !is_string($raw[$key]) || $raw[$key] === '') return new WP_Error('curtain_selection', 'Выберите материал, разновидность и оттенок штор или тюля.');
    }
    $material = $raw['curtain_material'];
    $variant = $raw['curtain_variant'];
    $shade = $raw['curtain_shade'];
    if (!isset($catalog[$material]['groups'][$variant])) return new WP_Error('curtain_selection', 'Выберите допустимое сочетание материала и разновидности.');
    $group = $catalog[$material]['groups'][$variant];
    foreach ($group['shades'] as $entry) {
        if ($entry['name'] === $shade) {
            return array(
                'curtain_material' => $material,
                'curtain_variant' => $variant,
                'curtain_shade' => $shade,
                'curtain_material_label' => $catalog[$material]['label'],
                'curtain_variant_label' => $group['label'],
            );
        }
    }
    return new WP_Error('curtain_selection', 'Оттенок не относится к выбранному материалу и разновидности.');
}

function loraleya_custom_order_curtain_keys() {
    return array('curtain_material', 'curtain_variant', 'curtain_shade', 'curtain_material_label', 'curtain_variant_label');
}
function loraleya_custom_order_curtain_color($fields) {
    return implode(' / ', array($fields['curtain_material_label'], $fields['curtain_variant_label'], $fields['curtain_shade']));
}
function loraleya_custom_order_notice_color($item) {
    if (!empty($item['curtain_material'])) {
        return 'Материал: ' . $item['curtain_material_label'] . '; разновидность: ' . $item['curtain_variant_label'] . '; оттенок: ' . $item['curtain_shade'];
    }
    return $item['color_name'];
}

CODE;
}
function llco_patch_template($source) {
    $old = <<<'CODE'
        <div class="co-product-field">
            <div class="co-ct-label">Цвет</div>
CODE;
    $new = <<<'CODE'
        <div class="co-product-grid llco-curtain-fields" data-curtain-fields hidden style="display:none">
            <label class="co-ct-field"><span class="co-ct-label">Материал</span><select class="co-ct-input" data-item-field="curtain_material" disabled><option value="">Выберите материал</option></select></label>
            <label class="co-ct-field"><span class="co-ct-label">Разновидность</span><select class="co-ct-input" data-item-field="curtain_variant" disabled><option value="">Выберите разновидность</option></select></label>
            <label class="co-ct-field"><span class="co-ct-label">Оттенок</span><select class="co-ct-input" data-item-field="curtain_shade" disabled><option value="">Выберите оттенок</option></select></label>
            <div class="co-ct-field" data-curtain-sample hidden><span class="co-ct-label">Образец ткани</span><span data-curtain-chip aria-hidden="true"></span><span data-curtain-sample-name></span></div>
            <p data-curtain-unavailable hidden>Палитра штор временно недоступна. Попробуйте позже.</p>
        </div>
        <div class="co-product-field" data-table-color-field>
            <div class="co-ct-label">Цвет</div>
CODE;
    $source = llco_replace($source,$old,$new,'template/card');
    $source = llco_replace($source, "'curtains'   => 'Шторы',", "'curtains'   => 'Шторы / тюль',", 'template/item type');
    $start = "<?php if (rtrim(home_url(), '/') === 'https://loraleya.ru/test'): ?>\n<style>#customOrderForm";
    $end = '<?php get_footer(); ?>';
    llco_require(substr_count($source,$start) === 1 && substr_count($source,$end) === 1,'Не найден единственный блок предпросмотра шага 05.');
    $a = strpos($source,$start); $b = strpos($source,$end,$a);
    llco_require($b !== false && strpos(substr($source,$a,$b-$a),'Отправка заявки по этому тестовому маршруту отключена.') !== false,'Не подтверждён старый preview-блок.');
    $replacement = <<<'CODE'
<?php
$llco_catalog = loraleya_custom_order_curtain_catalog();
?>
<style>
#customOrderForm{scroll-margin-top:120px}.llco-curtain-fields{margin-top:1rem;margin-bottom:1rem}.llco-curtain-fields[hidden],[data-table-color-field][hidden],[data-curtain-sample][hidden],[data-curtain-unavailable][hidden]{display:none!important}.llco-curtain-fields [data-curtain-chip]{display:inline-block;width:42px;height:42px;vertical-align:middle;border:1px solid #aa9566;border-radius:50%;margin-right:8px;background-size:cover;background-position:center}.llco-curtain-fields [data-curtain-sample-name]{vertical-align:middle}.llco-curtain-fields [data-curtain-unavailable]{grid-column:1/-1}
</style>
<script type="application/json" id="llco-curtain-catalog"><?php echo wp_json_encode(is_wp_error($llco_catalog) ? (object) array() : $llco_catalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>

CODE;
    $source = substr($source,0,$a).$replacement.substr($source,$b);
    return llco_replace($source,'Мы работаем с 17 цветами жаккардовой ткани. Если нужен оттенок вне палитры — напишите в комментарии, подберём ближайший вариант или предложим альтернативу.','Для столового текстиля доступна палитра жаккарда, для штор и тюля — оттенки выбранного материала. Если нужен другой оттенок, напишите в комментарии: менеджер предложит варианты.','template/FAQ');
}
function llco_patch_js($source) {
    $helper = <<<'CODE'
    // LORA-CUSTOM-ORDER-01: dependent choices sourced from WordPress.
    var curtainCatalog = {};
    try {
        var catalogNode = document.getElementById('llco-curtain-catalog');
        if (catalogNode) curtainCatalog = JSON.parse(catalogNode.textContent) || {};
    } catch (error) { curtainCatalog = {}; }

    function curtainField(card, name) { return card.querySelector('[data-item-field="curtain_' + name + '"]'); }
    function own(obj, key) { return obj && Object.prototype.hasOwnProperty.call(obj, key) ? obj[key] : null; }
    function setOptions(select, placeholder, options, value) {
        select.textContent = '';
        select.appendChild(new Option(placeholder, ''));
        options.forEach(function (option) { select.appendChild(new Option(option.label, option.value)); });
        select.value = options.some(function (option) { return option.value === value; }) ? value : '';
    }
    function curtainSelection(card) {
        var material = curtainField(card, 'material').value;
        var variant = curtainField(card, 'variant').value;
        var shade = curtainField(card, 'shade').value;
        var m = own(curtainCatalog, material);
        var g = m && own(m.groups, variant);
        var s = g && g.shades.find(function (entry) { return entry.name === shade; });
        return { material: material, variant: variant, shade: shade, m: m, g: g, s: s };
    }
    function syncCurtainFields(card, reset) {
        var box = card.querySelector('[data-curtain-fields]');
        var table = card.querySelector('[data-table-color-field]');
        var material = curtainField(card, 'material'), variant = curtainField(card, 'variant'), shade = curtainField(card, 'shade');
        var active = card.querySelector('[data-item-field="item_type"]').value === 'curtains';
        var m0 = reset ? '' : material.value, g0 = reset ? '' : variant.value, s0 = reset ? '' : shade.value;
        var available = Object.keys(curtainCatalog).length > 0;
        box.hidden = !active; box.style.display = active ? '' : 'none';
        table.hidden = active;
        card.querySelector('[data-item-field="quantity"]').max = active ? '999' : '';
        setOptions(material, 'Выберите материал', Object.keys(curtainCatalog).map(function (k) { return {value:k,label:curtainCatalog[k].label}; }), m0);
        var m = own(curtainCatalog, material.value);
        setOptions(variant, 'Выберите разновидность', m ? Object.keys(m.groups).map(function (k) { return {value:k,label:m.groups[k].label}; }) : [], g0);
        var g = m && own(m.groups, variant.value);
        setOptions(shade, 'Выберите оттенок', g ? g.shades.map(function (v) { return {value:v.name,label:v.name}; }) : [], s0);
        material.disabled = !active || !available;
        variant.disabled = !active || !m;
        shade.disabled = !active || !g;
        [material,variant,shade].forEach(function (el) { el.required = active; if (!active) clearFieldError(el); });
        box.querySelector('[data-curtain-unavailable]').hidden = available;
        var selection = curtainSelection(card);
        var sample = box.querySelector('[data-curtain-sample]'), chip = sample.querySelector('[data-curtain-chip]');
        sample.hidden = !selection.s;
        chip.style.backgroundImage = selection.s && selection.s.swatch ? 'url(' + JSON.stringify(selection.s.swatch) + ')' : '';
        chip.style.backgroundColor = selection.s && selection.s.hex ? selection.s.hex : '';
        sample.querySelector('[data-curtain-sample-name]').textContent = selection.s ? selection.s.name : '';
    }
    function prefillCurtains() {
        var q = new URLSearchParams(location.search);
        if (q.get('lora_item') !== 'curtains') return;
        var card = cards()[0]; if (!card) return;
        var type = card.querySelector('[data-item-field="item_type"]');
        type.value = 'curtains';
        type.dispatchEvent(new Event('change', {bubbles:true}));
        curtainField(card,'material').value = q.get('lora_material') || '';
        syncCurtainFields(card);
        curtainField(card,'variant').value = q.get('lora_variant') || '';
        syncCurtainFields(card);
        curtainField(card,'shade').value = q.get('lora_shade') || '';
        syncCurtainFields(card);
        var qty = q.get('lora_quantity');
        if (qty && /^\d{1,3}$/.test(qty) && Number(qty) >= 1 && Number(qty) <= 999) card.querySelector('[data-item-field="quantity"]').value = String(Number(qty));
        updateSummary();
        if (location.hash === '#customOrderForm') requestAnimationFrame(function () { form.scrollIntoView({block:'start'}); });
    }

CODE;
    $source = llco_replace($source,'    function itemFromCard(card) {',$helper.'    function itemFromCard(card) {','js/helpers');
    $source = llco_replace($source,"        return {\n            item_type: type,","        var item = {\n            item_type: type,",'js/item start');
    $source = llco_replace($source, <<<'CODE'
            comment: comment ? comment.value.trim() : ''
        };
CODE
    , <<<'CODE'
            comment: comment ? comment.value.trim() : ''
        };
        if (type === 'curtains') {
            var selection = curtainSelection(card);
            item.item_name = selection.material === 'tulle' ? 'Тюль' : 'Шторы';
            item.curtain_material = selection.material;
            item.curtain_variant = selection.variant;
            item.curtain_shade = selection.shade;
            item.color_slug = selection.s ? 'curtain-selection' : '';
            item.color_name = selection.s ? [selection.m.label, selection.g.label, selection.s.name].join(' / ') : '';
            item.quantity = quantity && quantity.value !== '' ? Number(quantity.value) : 0;
        }
        return item;
CODE
    ,'js/item end');
    $source = llco_replace($source,'    function updateOtherName(card) {',"    function updateOtherName(card) {\n        syncCurtainFields(card);",'js/card sync');
    $source = llco_replace($source, <<<'CODE'
            if (event.target.matches('[data-item-field="item_type"]')) {
                updateOtherName(event.target.closest('[data-item-card]'));
            }
CODE
    , <<<'CODE'
            if (event.target.matches('[data-item-field="item_type"]')) {
                updateOtherName(event.target.closest('[data-item-card]'));
            } else if (event.target.matches('[data-item-field^="curtain_"]')) {
                var curtainCard = event.target.closest('[data-item-card]');
                if (event.target === curtainField(curtainCard,'material')) {
                    curtainField(curtainCard,'variant').value = '';
                    curtainField(curtainCard,'shade').value = '';
                } else if (event.target === curtainField(curtainCard,'variant')) {
                    curtainField(curtainCard,'shade').value = '';
                }
                syncCurtainFields(curtainCard);
            }
CODE
    ,'js/change');
    $source = llco_replace($source, <<<'CODE'
            if (!item.color_slug) {
                colors.classList.add('co-item-colors--error');
                return { message: 'Выберите цвет позиции ' + itemNumber + '.', target: colors };
            }
CODE
    , <<<'CODE'
            if (item.item_type === 'curtains') {
                var selection = curtainSelection(card);
                if (!selection.s) {
                    var missing = !selection.m ? 'material' : (!selection.g ? 'variant' : 'shade');
                    var target = curtainField(card, missing);
                    target.classList.add('co-ct-input--error');
                    return {message: 'Выберите материал, разновидность и оттенок позиции ' + itemNumber + '.', target: target};
                }
                if (item.quantity > 999) {
                    quantity.classList.add('co-ct-input--error');
                    return {message: 'Количество штор или тюля: от 1 до 999.', target: quantity};
                }
            } else if (!item.color_slug) {
                colors.classList.add('co-item-colors--error');
                return { message: 'Выберите цвет позиции ' + itemNumber + '.', target: colors };
            }
CODE
    ,'js/validation');
    $source = llco_replace($source,"        updateOtherName(card);\n        syncItemTypeSelect(card);","        syncCurtainFields(card, true);\n        updateOtherName(card);\n        syncItemTypeSelect(card);",'js/reset');
    $source = llco_replace($source,"    updateSummary();\n\n    document.addEventListener('click'", "    prefillCurtains();\n    updateSummary();\n\n    document.addEventListener('click'",'js/prefill');
    return $source;
}
function llco_patch_workflow($source) {
    $old = 'function loraleya_custom_order_prepare_items( $raw_items, $include_pricing = false, $strict = true ) {';
    $source = llco_replace($source,$old,llco_catalog_source()."\nfunction loraleya_custom_order_prepare_items( \$raw_items, \$include_pricing = false, \$strict = true, \$existing_items = array() ) {",'workflow/helpers');
    $source = llco_replace($source, <<<'CODE'
    $items       = array();

    foreach ( array_values( $raw_items ) as $index => $raw ) {
CODE
    , <<<'CODE'
    $items       = array();
    $existing_items = is_array($existing_items) ? array_values($existing_items) : array();
    $curtain_catalog = null;
    // The manager's current form does not change item identities or colors.
    // Preserve stored, previously validated fabric selections, not client-supplied copies.
    if ($include_pricing && $existing_items) {
        $has_curtains = false;
        foreach ($existing_items as $stored) if (is_array($stored) && !empty($stored['curtain_material'])) $has_curtains = true;
        if ($has_curtains) {
            $posted_rows = array_values($raw_items);
            if (count($posted_rows) !== count($existing_items)) return new WP_Error('curtain_edit', 'Состав заявки изменён. Перезагрузите страницу.');
            foreach ($existing_items as $i => $stored) {
                $posted = $posted_rows[$i];
                if (!is_array($stored) || !is_array($posted) || ($posted['item_type'] ?? null) !== ($stored['item_type'] ?? '') || ($posted['color_slug'] ?? null) !== ($stored['color_slug'] ?? '')) return new WP_Error('curtain_edit', 'Состав заявки изменён. Перезагрузите страницу.');
            }
        }
    }
    foreach ( array_values( $raw_items ) as $index => $raw ) {
CODE
    ,'workflow/items init');
    $source = llco_replace($source, <<<'CODE'
        $item_type = isset( $raw['item_type'] ) ? sanitize_key( $raw['item_type'] ) : '';
CODE
    , <<<'CODE'
        foreach (array('item_type','item_name','size','color_slug','quantity','comment','unit_price') as $field) {
            if (isset($raw[$field]) && !is_string($raw[$field]) && !is_int($raw[$field]) && !is_float($raw[$field])) return new WP_Error('invalid_item', 'Некорректные данные изделия ' . ($index + 1) . '.');
        }
        $item_type = isset( $raw['item_type'] ) ? sanitize_key( $raw['item_type'] ) : '';
CODE
    ,'workflow/input types');
    $source = llco_replace($source, <<<'CODE'
        $item_name = mb_substr( $item_name, 0, 120 );
CODE
    , <<<'CODE'
        $curtain_fields = array();
        $stored = $existing_items[$index] ?? array();
        if ($include_pricing && !empty($stored['curtain_material'])) {
            if ($item_type !== 'curtains' || ($raw['color_slug'] ?? '') !== $stored['color_slug']) return new WP_Error('curtain_edit', 'Материал заявки не может быть изменён этой формой.');
            foreach (loraleya_custom_order_curtain_keys() as $key) {
                if (!isset($stored[$key]) || !is_string($stored[$key]) || $stored[$key] === '') return new WP_Error('curtain_edit', 'Неполные сохранённые параметры штор.');
                $curtain_fields[$key] = $stored[$key];
            }
        } elseif ($item_type === 'curtains' && !$include_pricing) {
            if ($curtain_catalog === null) $curtain_catalog = loraleya_custom_order_curtain_catalog();
            $curtain_fields = loraleya_custom_order_curtain_fields($raw, $curtain_catalog);
            if (is_wp_error($curtain_fields)) return $curtain_fields;
            $item_name = $curtain_fields['curtain_material'] === 'tulle' ? 'Тюль' : 'Шторы';
        } elseif ($item_type === 'curtains' && $include_pricing && (!$stored || ($stored['item_type'] ?? '') !== 'curtains')) {
            return new WP_Error('curtain_edit', 'Нельзя создать новую позицию штор редактированием заявки.');
        }
        if ($curtain_fields) {
            $raw_quantity = $raw['quantity'] ?? null;
            if ((!is_string($raw_quantity) && !is_int($raw_quantity)) || !preg_match('/^[0-9]{1,3}$/D', (string) $raw_quantity) || (int) $raw_quantity < 1 || (int) $raw_quantity > 999 || $size === '' || mb_strlen($size) > 160) return new WP_Error('curtain_dimensions', 'Укажите размер и целое количество от 1 до 999 для штор или тюля.');
            $quantity = (int) $raw_quantity;
            $color_slug = 'curtain-' . hash('sha256', wp_json_encode(array($curtain_fields['curtain_material'], $curtain_fields['curtain_variant'], $curtain_fields['curtain_shade']), JSON_UNESCAPED_UNICODE));
            $color_name = loraleya_custom_order_curtain_color($curtain_fields);
        }
        $item_name = mb_substr( $item_name, 0, 120 );
CODE
    ,'workflow/curtain validation');
    $source = llco_replace($source,'! $color_term instanceof WP_Term || $quantity < 1','( ! $curtain_fields && ! $color_term instanceof WP_Term ) || $quantity < 1','workflow/strict validation');
    $source = llco_replace($source, <<<'CODE'
        if ( $include_pricing ) {
            $unit_price = isset( $raw['unit_price'] )
CODE
    , <<<'CODE'
        if ($curtain_fields) $item = array_merge($item, $curtain_fields);
        if ( $include_pricing ) {
            $unit_price = isset( $raw['unit_price'] )
CODE
    ,'workflow/store fields');
    $source = llco_replace($source, "loraleya_custom_order_prepare_items( isset( \$input['items'] ) ? \$input['items'] : array(), true, false )", "loraleya_custom_order_prepare_items( isset( \$input['items'] ) ? \$input['items'] : array(), true, false, \$old['items'] )",'workflow/admin save');
    $source = llco_replace($source, <<<'CODE'
                <p><label>Цвет</label><input value="<?php echo esc_attr( isset( $item['color_name'] ) ? $item['color_name'] : '' ); ?>" readonly></p>
CODE
    , <<<'CODE'
                <?php if (!empty($item['curtain_material'])) : ?>
                    <p><label>Материал</label><input value="<?php echo esc_attr($item['curtain_material_label']); ?>" readonly></p>
                    <p><label>Разновидность</label><input value="<?php echo esc_attr($item['curtain_variant_label']); ?>" readonly></p>
                    <p><label>Оттенок</label><input value="<?php echo esc_attr($item['curtain_shade']); ?>" readonly></p>
                <?php else : ?>
                    <p><label>Цвет</label><input value="<?php echo esc_attr( isset( $item['color_name'] ) ? $item['color_name'] : '' ); ?>" readonly></p>
                <?php endif; ?>
CODE
    ,'workflow/manager display');
    $source = llco_replace($source, <<<'CODE'
                'line_total' => isset( $item['line_total'] ) ? (string) loraleya_custom_order_decimal( $item['line_total'] ) : '',
            );
CODE
    , <<<'CODE'
                'line_total' => isset( $item['line_total'] ) ? (string) loraleya_custom_order_decimal( $item['line_total'] ) : '',
            );
            // Keep the old confirmation format byte-for-byte compatible for table textiles.
            if (!empty($item['curtain_material'])) {
                $last = count($snapshot_items) - 1;
                foreach (loraleya_custom_order_curtain_keys() as $key) $snapshot_items[$last][$key] = (string) ($item[$key] ?? '');
            }
CODE
    ,'workflow/confirmation snapshot');
    $source = llco_replace($source, <<<'CODE'
    $order_item->add_meta_data( '_ll_individual_color_slug', $item['color_slug'], true );
CODE
    , <<<'CODE'
    $order_item->add_meta_data( '_ll_individual_color_slug', $item['color_slug'], true );
    if (!empty($item['curtain_material'])) {
        $order_item->add_meta_data('Материал', $item['curtain_material_label'], true);
        $order_item->add_meta_data('Разновидность', $item['curtain_variant_label'], true);
        $order_item->add_meta_data('Оттенок', $item['curtain_shade'], true);
        foreach (loraleya_custom_order_curtain_keys() as $key) $order_item->add_meta_data('_ll_individual_' . $key, $item[$key], true);
    }
CODE
    ,'workflow/WooCommerce');
    return $source;
}
function llco_patch_functions($source) {
    return llco_replace($source,"            \$item['color_name'],\n            \$item['quantity'] . ' шт.',","            loraleya_custom_order_notice_color(\$item),\n            \$item['quantity'] . ' шт.',",'functions/owner and customer email',2);
}
function llco_patch_modal($source) {
    $source = llco_replace($source,"if(active&&entry.category==='curtains'){u.searchParams.set('lora_material',active);","if(active&&(entry.category==='curtains'||entry.category==='tulle')){u.searchParams.set('lora_material',active);",'modal/tulle route');
    $source = llco_replace($source,"if(v)u.searchParams.set('lora_shade',v.name);}order.href=u.toString();}","if(v)u.searchParams.set('lora_shade',v.name);const qty=Number(by('qty').value);if(Number.isInteger(qty)&&qty>=1&&qty<=999)u.searchParams.set('lora_quantity',String(qty));}order.href=u.toString();}\nby('qty').addEventListener('input',link);order.addEventListener('click',link);",'modal/quantity');
    return llco_replace($source,"order.hidden=entry.category!=='curtains';","order.hidden=entry.category!=='curtains'&&entry.category!=='tulle';",'modal/tulle button');
}
function llco_build($original) {
    $patches = ['page-individualnyy-zakaz.php'=>'llco_patch_template','assets/js/custom-order.js'=>'llco_patch_js','inc/custom-order-workflow.php'=>'llco_patch_workflow','functions.php'=>'llco_patch_functions','page-curtains.php'=>'llco_patch_modal'];
    $out = [];
    foreach ($patches as $name => $patch) {
        llco_require(isset($original[$name]) && hash('sha256',$original[$name]) === LLCO_HASHES[$name],"Исходный SHA-256 не совпадает: {$name}.");
        $source = str_replace("\r\n", "\n", $original[$name]);
        $new = $patch($source);
        llco_require($new !== $source,"Нет изменений: {$name}.");
        if (substr($name,-4) === '.php') token_get_all($new,TOKEN_PARSE);
        $out[$name] = $new;
    }
    return $out;
}

// Installer runtime: local paths, protected backup, and reversible deployment.
function llco_path($root,$name) {
    $path = $root.'/'.$name;
    llco_require(is_file($path) && !is_link($path) && realpath($path) === $path,"Недопустимый путь: {$name}.");
    return $path;
}
function llco_read($root) {
    $out = [];
    foreach (LLCO_HASHES as $name => $sha) {
        $bytes = file_get_contents(llco_path($root,$name));
        llco_require(is_string($bytes),"Не удалось прочитать {$name}.");
        $out[$name] = $bytes;
    }
    return $out;
}
function llco_backup_data($original,$new) {
    $files = [];
    foreach ($original as $name => $bytes) $files[$name] = ['old'=>base64_encode($bytes),'old_sha256'=>hash('sha256',$bytes),'new_sha256'=>hash('sha256',$new[$name])];
    return ['task'=>'LORA-CUSTOM-ORDER-01','site'=>LLCO_BASE,'created_utc'=>gmdate('c'),'files'=>$files];
}
function llco_load_backup($path) {
    llco_require(is_file($path) && !is_link($path),'Резервная копия отсутствует или небезопасна.');
    $bytes = file_get_contents($path);
    llco_require(is_string($bytes) && substr($bytes,0,strlen(LLCO_PREFIX)) === LLCO_PREFIX,'Неверный формат резервной копии.');
    $data = json_decode(substr($bytes,strlen(LLCO_PREFIX)),true);
    llco_require(is_array($data) && ($data['task']??'') === 'LORA-CUSTOM-ORDER-01' && ($data['site']??'') === LLCO_BASE && isset($data['files']) && array_keys($data['files']) === array_keys(LLCO_HASHES),'Неверный состав резервной копии.');
    $old = [];
    foreach (LLCO_HASHES as $name=>$sha) {
        $row = $data['files'][$name];
        $value = base64_decode($row['old']??'',true);
        llco_require(is_string($value) && hash('sha256',$value)===$sha && ($row['old_sha256']??'')===$sha,"Повреждена резервная копия {$name}.");
        $old[$name]=$value;
    }
    $new = llco_build($old);
    foreach ($new as $name=>$bytes) llco_require(hash('sha256',$bytes)===($data['files'][$name]['new_sha256']??''),"Резервная копия не соответствует версии установщика: {$name}.");
    return [$old,$new];
}
function llco_write_backup($path,$original,$new) {
    $json = json_encode(llco_backup_data($original,$new),JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    llco_require(!file_exists($path) && !is_link($path),'Резервная копия уже существует.');
    $h = fopen($path,'xb'); llco_require(is_resource($h),'Не удалось создать резервную копию.');
    $bytes = LLCO_PREFIX.$json;
    try {
        llco_require(chmod($path,0600),'Не удалось ограничить права резервной копии.');
        llco_require(fwrite($h,$bytes) === strlen($bytes) && fflush($h),'Не удалось записать резервную копию.');
    } finally { fclose($h); }
    llco_require(file_get_contents($path)===$bytes,'Контрольное чтение резервной копии не прошло.');
    llco_load_backup($path);
}
function llco_stage($path,$bytes) {
    llco_require(is_writable(dirname($path)),"Каталог недоступен для записи: ".basename($path));
    $tmp = tempnam(dirname($path),'.llco-');
    llco_require(is_string($tmp) && dirname($tmp)===dirname($path),'Не удалось создать временный файл рядом с исходником.');
    try {
        llco_require(file_put_contents($tmp,$bytes)===strlen($bytes),'Не удалось записать временный файл.');
        llco_require(chmod($tmp,fileperms($path)&0777),'Не удалось сохранить права доступа.');
        llco_require(hash_file('sha256',$tmp)===hash('sha256',$bytes),'Ошибка контрольного чтения временного файла.');
        return $tmp;
    } catch (Throwable $e) { @unlink($tmp); throw $e; }
}
function llco_deploy($root,$from,$to) {
    // Every replacement and its emergency restore copy are staged before the first rename.
    $staged=[]; $restore=[]; $done=[];
    try {
        foreach ($to as $name=>$bytes) {
            $path=llco_path($root,$name);
            llco_require(hash_file('sha256',$path)===hash('sha256',$from[$name]),"Файл изменился после проверки: {$name}.");
            if ($bytes===$from[$name]) continue;
            $staged[$name]=llco_stage($path,$bytes);
            $restore[$name]=llco_stage($path,$from[$name]);
        }
        foreach ($staged as $name=>$tmp) {
            $path=llco_path($root,$name);
            llco_require(hash_file('sha256',$path)===hash('sha256',$from[$name]),"Конкурирующее изменение: {$name}.");
            llco_require(rename($tmp,$path),"Не удалось заменить {$name}.");
            $done[]=$name;
            clearstatcache(true,$path);
            if (function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
            llco_require(hash_file('sha256',$path)===hash('sha256',$to[$name]),"Контрольное чтение после замены: {$name}.");
        }
    } catch (Throwable $e) {
        $failed=[];
        foreach (array_reverse($done) as $name) {
            $path=$root.'/'.$name;
            if (!is_file($path) || is_link($path) || hash_file('sha256',$path)!==hash('sha256',$to[$name]) || !@rename($restore[$name],$path) || hash_file('sha256',$path)!==hash('sha256',$from[$name])) $failed[]=$name;
            elseif (function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
        }
        throw new RuntimeException($e->getMessage().($failed?' Аварийное восстановление не завершено: '.implode(', ',$failed).'. Нужна проверка backup.':' Изменённые файлы восстановлены.'),0,$e);
    } finally {
        foreach (array_merge(array_values($staged),array_values($restore)) as $tmp) if (is_file($tmp)) @unlink($tmp);
    }
}
function llco_catalog_check() {
    // Preflight before loading the new workflow. Same allowed material/group structure.
    $groups=['velvet'=>['plain','pattern'],'jacquard'=>['plain','pattern'],'canvas'=>['plain'],'linen-look'=>['plain'],'chenille'=>['plain'],'tulle'=>['mesh','linen-look','embroidered','colored']];
    $page=get_page_by_path('curtains',OBJECT,'page');
    llco_require($page && $page->post_status==='publish','Страница curtains не найдена или не опубликована.');
    $values=get_post_meta($page->ID,'lora_curtains_catalog_v2',false);
    llco_require(count($values)===1,'Ожидается одна запись lora_curtains_catalog_v2.');
    $catalog=is_string($values[0])?json_decode($values[0],true):$values[0];
    llco_require(is_array($catalog) && isset($catalog['items']) && is_array($catalog['items']),'Некорректная структура каталога.');
    $count=0;
    foreach ($groups as $material=>$variants) foreach ($variants as $variant) {
        $rows=$catalog['items'][$material][$variant]??null;
        llco_require(is_array($rows)&&$rows,"Нет вариантов {$material}/{$variant}.");
        $seen=[];
        foreach ($rows as $row) {
            $name=is_array($row)?($row['name']??null):null;
            llco_require(is_string($name)&&$name!==''&&sanitize_text_field($name)===$name&&mb_strlen($name)<=120&&!isset($seen[$name]),"Некорректное или повторяющееся имя {$material}/{$variant}.");
            $seen[$name]=true; $count++;
        }
    }
    return $count;
}
function llco_rollback_guard() {
    global $wpdb;
    // The old workflow cannot safely edit records created with the new fabric schema.
    $like='%'.$wpdb->esc_like('curtain_material').'%';
    $ids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s",'_ll_items',$like));
    llco_require(!$wpdb->last_error,'Не удалось проверить заявки перед откатом.');
    foreach ($ids as $id) {
        $items=get_post_meta((int)$id,'_ll_items',true);
        foreach ((array)$items as $item) if (is_array($item)&&!empty($item['curtain_material'])) throw new RuntimeException('Откат заблокирован: есть заявки с новыми параметрами ткани. Сначала согласуйте сохранение/удаление тестовых заявок.');
    }
    $table=$wpdb->prefix.'woocommerce_order_itemmeta';
    $found=$wpdb->get_var($wpdb->prepare("SELECT meta_id FROM `{$table}` WHERE meta_key = %s LIMIT 1",'_ll_individual_curtain_material'));
    llco_require(!$wpdb->last_error,'Не удалось проверить WooCommerce перед откатом.');
    llco_require(!$found,'Откат заблокирован: существует WooCommerce-заказ с новыми параметрами ткани.');
}
function llco_state($current,$old,$new) {
    $nOld=0;$nNew=0;
    foreach ($old as $name=>$bytes) {
        if ($current[$name]===$bytes) $nOld++;
        elseif ($current[$name]===$new[$name]) $nNew++;
        else throw new RuntimeException("Файл {$name} не соответствует ни исходной, ни установленной версии. Автоматическая запись запрещена.");
    }
    return $nOld===count($old)?'ORIGINAL':($nNew===count($old)?'INSTALLED':'PARTIAL');
}
function llco_maintenance($operation) {
    $path=__DIR__.'/.maintenance';
    llco_require(!file_exists($path)&&!is_link($path),'Тестовый WordPress уже находится в режиме обслуживания.');
    $h=fopen($path,'xb'); llco_require(is_resource($h),'Не удалось включить режим обслуживания.');
    $data='<?php $upgrading = '.time().';';
    try {
        llco_require(fwrite($h,$data)===strlen($data)&&fflush($h),'Не удалось записать maintenance-маркер.');
        fclose($h); $h=null;
        $operation();
    } finally {
        if (is_resource($h)) fclose($h);
        if (is_file($path)&&file_get_contents($path)===$data) @unlink($path);
    }
}
function llco_html($value) { return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }

// CLI import permits local syntax/patch tests only. No deployment from CLI.
if (PHP_SAPI === 'cli') return;
if (basename(realpath(__DIR__)?:'') !== 'test' || !is_file(__DIR__.'/wp-load.php') || strtolower($_SERVER['HTTP_HOST']??'')!=='loraleya.ru' || parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)!=='/test/lora-custom-order-01.php') {
    http_response_code(403); exit('TEST ONLY');
}
require_once __DIR__.'/wp-load.php';
if (!is_ssl() || !is_user_logged_in() || !current_user_can('manage_options') || !current_user_can('manage_woocommerce')) {
    http_response_code(403); exit('Войдите администратором именно тестового WordPress по HTTPS.');
}
nocache_headers();
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$error='';$message='';$state='HOLD';$count=null;$hashes=[];$hasBackup=false;
try {
    global $wpdb;
    llco_require(realpath(ABSPATH)===realpath(__DIR__) && rtrim(home_url(),'/')===LLCO_BASE && rtrim(site_url(),'/')===LLCO_BASE,'Не подтверждён тестовый WordPress.');
    foreach (['home','siteurl'] as $key) {
        $dbValue=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key));
        llco_require(is_string($dbValue)&&rtrim($dbValue,'/')===LLCO_BASE,'Не подтверждена тестовая БД ('.$key.').');
    }
    llco_require(class_exists('WooCommerce')&&function_exists('mb_strlen'),'Необходимы WooCommerce и mbstring.');
    $root=realpath(__DIR__.'/wp-content/themes/loraleya');
    llco_require(is_string($root)&&$root===realpath(__DIR__).'/wp-content/themes/loraleya'&&realpath(get_template_directory())===$root&&realpath(get_stylesheet_directory())===$root,'Не подтверждена активная тестовая тема loraleya.');
    $backup=__DIR__.'/'.LLCO_BACKUP;
    $lock=fopen(__FILE__,'rb');llco_require(is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB),'Другая операция установщика уже выполняется.');
    try {
        $current=llco_read($root);
        $hasBackup=file_exists($backup)||is_link($backup);
        if ($hasBackup) { [$old,$new]=llco_load_backup($backup); }
        else { $old=$current; $new=llco_build($old); }
        $state=llco_state($current,$old,$new);
        // Catalog availability must not prevent a code rollback.
        try { $count=llco_catalog_check(); } catch (Throwable $e) { if ($state==='ORIGINAL') throw $e; $message=$e->getMessage(); }
        if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
            $action=isset($_POST['llco_action'])&&is_string($_POST['llco_action'])?$_POST['llco_action']:'';
            $nonce=isset($_POST['_wpnonce'])&&is_string($_POST['_wpnonce'])?$_POST['_wpnonce']:'';
            llco_require(in_array($action,['install','rollback'],true)&&wp_verify_nonce($nonce,'llco_custom_order_01_'.$action),'Недействительное подтверждение операции.');
            if ($action==='install') {
                llco_require($state==='ORIGINAL','Установка возможна только из исходного состояния. При PARTIAL сначала выполните откат.');
                llco_require($count!==null,'Каталог не прошёл проверку.');
                if (!$hasBackup) { llco_write_backup($backup,$old,$new); $hasBackup=true; }
                llco_maintenance(function()use($root,$old,$new){llco_deploy($root,$old,$new);});
                $state=llco_state(llco_read($root),$old,$new);
                llco_require($state==='INSTALLED','Не подтверждена установка.');
                $message='INSTALL=PASS. Пять файлов изменены, SHA-256 подтверждены. Нужна функциональная проверка в браузере.';
            } else {
                llco_require($hasBackup&&$state!=='ORIGINAL','Нет установленной версии для отката.');
                llco_rollback_guard();
                llco_maintenance(function()use($root,$current,$old){llco_deploy($root,$current,$old);});
                $state=llco_state(llco_read($root),$old,$new);
                llco_require($state==='ORIGINAL','Не подтверждён откат.');
                $message='ROLLBACK=PASS. Все исходные SHA-256 восстановлены. Резервная копия сохранена.';
            }
        }
        foreach (llco_read($root) as $name=>$bytes) $hashes[$name]=hash('sha256',$bytes);
    } finally { flock($lock,LOCK_UN); fclose($lock); }
} catch (Throwable $e) { $error=$e->getMessage(); $state='HOLD'; }
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>LORA-CUSTOM-ORDER-01</title><style>body{font:16px/1.6 system-ui,sans-serif;background:#f6f4f0;color:#242321;max-width:900px;margin:3rem auto;padding:0 1rem}main{background:white;padding:2rem;border:1px solid #d6d1c8}code{overflow-wrap:anywhere;font-size:12px}button{padding:.75rem 1.1rem;border:1px solid #333;background:#fff;color:#222;cursor:pointer}form{margin:1rem 0}.error{color:#a11616}.ok{color:#165b32}</style></head><body><main>
<h1>LORA-CUSTOM-ORDER-01</h1><p>Только тестовая площадка: https://loraleya.ru/test/</p>
<p><strong>STATE: <?php echo llco_html($state); ?></strong> · Каталог: <?php echo $count===null?'не проверен':llco_html($count.' вариантов'); ?> · Backup: <?php echo $hasBackup?'есть':'нет'; ?></p>
<?php if($error!==''): ?><p class="error"><?php echo llco_html($error); ?></p><?php endif; ?>
<?php if($message!==''): ?><p class="ok"><?php echo llco_html($message); ?></p><?php endif; ?>
<?php if($state==='ORIGINAL'&&$count!==null&&$error===''): ?>
<p>Исходные SHA-256, контрольные участки и синтаксис PHP проверены. Установка сохранит исходники пяти файлов в защищённом backup-файле. Метаполе каталога и заявки не изменяются.</p>
<form method="post"><input type="hidden" name="llco_action" value="install"><?php wp_nonce_field('llco_custom_order_01_install'); ?><button type="submit">Установить на тестовый сайт</button></form>
<?php elseif(($state==='INSTALLED'||$state==='PARTIAL')&&$hasBackup&&$error===''): ?>
<p>Откат восстанавливает точные исходные файлы. Если уже созданы заявки или WooCommerce-заказы с новыми параметрами ткани, автоматический откат блокируется для сохранности данных.</p>
<form method="post"><input type="hidden" name="llco_action" value="rollback"><?php wp_nonce_field('llco_custom_order_01_rollback'); ?><button type="submit">Откатить установку</button></form>
<?php endif; ?>
<?php if($hashes): ?><details><summary>Контрольные SHA-256 файлов</summary><?php foreach($hashes as $name=>$sha): ?><p><?php echo llco_html($name); ?><br><code><?php echo llco_html($sha); ?></code></p><?php endforeach; ?></details><?php endif; ?>
<p>После приёмки сохраните backup вне публичного каталога и удалите временный установщик с тестового сайта. Не удаляйте действующие файлы темы.</p></main></body></html>
