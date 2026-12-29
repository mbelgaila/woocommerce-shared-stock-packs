<?php

add_filter('woocommerce_order_button_text', function ($text) {
    return defined('US_LIVE_CHECKOUT') && US_LIVE_CHECKOUT ? 'Pagar y realizar pedido' : $text;
});

add_filter('woocommerce_cart_ready_to_calc_shipping', function ($ready) {
    if (!us_checkout_enabled()) {
        return $ready;
    }

    $checkout = (defined('WOOCOMMERCE_CHECKOUT') && WOOCOMMERCE_CHECKOUT)
        || (did_action('wp') && is_checkout());
    $customer = WC()->customer;

    return $ready && $checkout && $customer
        && WC_Validation::is_postcode($customer->get_shipping_postcode(), $customer->get_shipping_country());
});

function us_bag_pack_price(WC_Product $product): float {
    return (float) $product->get_meta($product->get_slug() === US_BRAS
        ? '_us_three_bags_eur' : '_us_preview_two_bags_eur');
}

function us_bag_pack_size(array $item): int {
    if (!empty($item['us_bra_three_pack'])) {
        return 3;
    }
    return empty($item['us_shoe_two_pack']) ? 1 : 2;
}

add_filter('woocommerce_add_cart_item_data', function ($data, $product_id, $variation_id, $quantity) {
    if (!us_checkout_enabled() || ($_POST['us_shoe_offer'] ?? '') !== '1') {
        return $data;
    }
    $product = wc_get_product($product_id);
    if (!$product || us_bag_pack_price($product) <= 0) {
        return $data;
    }
    if ($product->get_slug() === US_BRAS && (float) $quantity === 3.0) {
        $data['us_bra_three_pack'] = true;
    } elseif ($product->get_slug() === US_SHOES && (float) $quantity === 2.0
        && get_post_meta($product_id, '_us_local_shared_shoe_stock', true) === 'yes') {
        $data['us_shoe_two_pack'] = true;
    }
    return $data;
}, 10, 4);

add_action('woocommerce_before_calculate_totals', function ($cart) {
    foreach ($cart->get_cart() as $key => $item) {
        $units = us_bag_pack_size($item);
        if ($units === 1) {
            continue;
        }

        // One WooCommerce unit represents one physical bag, including on order lines.
        $product = clone $item['data'];
        $pack_price = us_bag_pack_price($product);
        if ($pack_price <= 0) {
            continue;
        }
        $product->set_price($pack_price / $units);
        $cart->cart_contents[$key]['data'] = $product;
    }
});

add_filter('woocommerce_cart_item_price', function ($price, $item) {
    if (us_bag_pack_size($item) === 1 || us_bag_pack_price($item['data']) <= 0) {
        return $price;
    }

    $product = $item['data'];
    $pack_price = us_bag_pack_price($product);
    $display_price = wc_get_price_to_display($product, ['price' => $pack_price, 'display_context' => 'cart']);
    return wc_price($display_price) . ' <small>/ pack</small>';
}, 10, 2);

add_filter('woocommerce_get_item_data', function ($data, $item) {
    $units = us_bag_pack_size($item);
    if ($units > 1) {
        $data[] = ['key' => 'Oferta', 'value' => sprintf('Pack de %d bolsas', $units)];
    }
    return $data;
}, 10, 2);

add_filter('woocommerce_cart_item_quantity', function ($html, $key, $item) {
    $units = us_bag_pack_size($item);
    if ($units === 1) {
        return $html;
    }

    $product = $item['data'];
    $max = $product->get_max_purchase_quantity();
    return woocommerce_quantity_input([
        'input_name' => "cart[{$key}][qty]",
        'input_value' => $item['quantity'],
        'min_value' => $units,
        'max_value' => $max < 0 ? -1 : $max - ($max % $units),
        'step' => $units,
        'product_name' => 'Bolsas incluidas en los packs',
    ], $product, false) . ' <small>bolsas</small>';
}, 10, 3);

function us_validate_shoe_pack_quantity($item, $quantity): bool {
    $units = us_bag_pack_size($item);
    if ($units === 1 || (us_bag_pack_price($item['data']) > 0 && fmod((float) $quantity, $units) === 0.0)) {
        return true;
    }

    $message = sprintf('Este pack se compra en grupos de %d bolsas. Revisa la cantidad o retíralo del carrito.', $units);
    if (!wc_has_notice($message, 'error')) {
        wc_add_notice($message, 'error');
    }
    return false;
}

add_filter('woocommerce_update_cart_validation', function ($valid, $key, $item, $quantity) {
    return $valid && us_validate_shoe_pack_quantity($item, $quantity);
}, 10, 4);

add_action('woocommerce_check_cart_items', function () {
    foreach (WC()->cart->get_cart() as $item) {
        us_validate_shoe_pack_quantity($item, $item['quantity']);
    }
});

add_action('woocommerce_checkout_create_order_line_item', function ($line, $key, $item) {
    $units = us_bag_pack_size($item);
    if ($units > 1) {
        $line->add_meta_data('Oferta', sprintf('Pack de %d bolsas', $units), true);
        $line->add_meta_data($units === 3 ? '_us_bra_three_pack' : '_us_shoe_two_pack', 'yes', true);
    }
}, 10, 3);

add_filter('woocommerce_order_again_cart_item_data', function ($data, $line) {
    if ($line->get_meta('_us_shoe_two_pack') === 'yes') {
        $data['us_shoe_two_pack'] = true;
    }
    if ($line->get_meta('_us_bra_three_pack') === 'yes') {
        $data['us_bra_three_pack'] = true;
    }
    return $data;
}, 10, 2);
