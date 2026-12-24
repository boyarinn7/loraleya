#!/bin/sh
set -eu
dest="$1"
curl -fsSL --proto '=https' --proto-redir '=https' --max-time 100 https://downloads.wordpress.org/plugin/woocommerce.11.4.1.zip -o "$dest/wc.zip"
curl -fsSL --proto '=https' --proto-redir '=https' --max-time 60 https://raw.githubusercontent.com/WordPress/WordPress/6.8.3/wp-includes/formatting.php -o "$dest/wp-formatting.php"
echo "6070f03b539574e8f74e1fecbe46f310f8319bdc5b75e67f2c080c1f0834b478  $dest/wc.zip" | sha256sum -c -
echo "13af9f31642a1e5fe34360a969ccec348f62d25ab7d6bd9c02d1c8251e01bd76  $dest/wp-formatting.php" | sha256sum -c -
unzip -q "$dest/wc.zip" woocommerce/src/Enums/ProductTaxStatus.php woocommerce/includes/class-wc-shipping-rate.php woocommerce/includes/wc-formatting-functions.php woocommerce/includes/wc-cart-functions.php -d "$dest"
