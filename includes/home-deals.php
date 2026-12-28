<?php
// Card wording: edit here. {percent} = highest active discount in that deals group (filled by paila-demo-catalog.js).
// none_* shows when the group has no active discount.
$copy = ['title' => 'Save up to', 'amount' => '{percent}%', 'none_title' => 'Explore', 'none_amount' => 'Deals',
  'paragraph' => 'Explore Our Furniture &amp; Home Furnishing Range'];
$items = [
  ['tag' => '<div
            style="
              -webkit-transform: translate3d(0, 120px, 0) scale3d(1, 1, 1)
                rotateX(0) rotateY(0) rotateZ(0) skew(0, 0);
              -moz-transform: translate3d(0, 120px, 0) scale3d(1, 1, 1)
                rotateX(0) rotateY(0) rotateZ(0) skew(0, 0);
              -ms-transform: translate3d(0, 120px, 0) scale3d(1, 1, 1)
                rotateX(0) rotateY(0) rotateZ(0) skew(0, 0);
              transform: translate3d(0, 120px, 0) scale3d(1, 1, 1) rotateX(0)
                rotateY(0) rotateZ(0) skew(0, 0);
            "
            class="get-discount-single-item"
          >', 'price_class' => 'discount-price mb-20', 'group' => 'Furniture Deals', 'image' => 'assets/images/products/home-kitchen/sofa.png'],
  ['tag' => '<div class="get-discount-single-item misty-rose">', 'price_class' => 'discount-price mb-20 red-rose', 'group' => 'Books Deals', 'image' => 'assets/images/products/books/book.png'],
  ['tag' => '<div class="get-discount-single-item linen">', 'price_class' => 'discount-price mb-20 color-two', 'group' => 'Fashion Deals', 'image' => 'assets/images/products/fashion/shirt.png'],
  ['tag' => '<div class="get-discount-single-item light-cyan">', 'price_class' => 'discount-price mb-20 main-color', 'group' => 'Gadgets Deals', 'image' => 'assets/images/products/accessories/bug-and-book.png'],
];
foreach ($items as $i): $c = $i + $copy; /* add 'title', 'amount' etc. to one card to override */ ?>
          <?= $i['tag'] ?>
            <div class="get-discount-content">
              <h3 class="discount-title" data-deal="<?= $c['group'] ?>" data-title="<?= $c['title'] ?>" data-amount="<?= $c['amount'] ?>"><?= $c['none_title'] ?></h3>
              <div class="<?= $c['price_class'] ?>"><?= $c['none_amount'] ?></div>
              <div class="discount-paragraph">
                <?= $c['paragraph'] ?>
              </div>
            </div>
            <div class="get-discount-thumbnail-wrap">
              <img
                src="<?= $i['image'] ?>"
                loading="lazy"
                alt=""
                class="discount-image"
              />
            </div>
          </div>
<?php endforeach; ?>
