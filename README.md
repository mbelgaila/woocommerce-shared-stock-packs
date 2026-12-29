# Product packs with shared stock (WooCommerce, PHP)

One file from my own online store, which sells laundry bags one by one or in packs of 2 or 3.

**The problem:** a pack must have its own price, but every bag comes from the same stock. A separate "pack" product would mean two stock numbers for the same bags.

**The solution:** one unit in the cart is always one physical bag. The pack only changes the price and the allowed quantities.

- The pack price is read on the server. The browser never sends a price.
- A pack line only accepts multiples of 2 or 3. This is checked when the cart changes and again before checkout.
- The pack is saved on the order line, so "order again" keeps the offer.

`US_SHOES`, `US_BRAS` (product slugs) and `us_checkout_enabled()` are defined in another file of the theme, so this file does not run on its own.

Built with OpenAI Codex.

Mohamed Belgaila
