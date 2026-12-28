<?php
$items = [
  ['href' => 'furniture-category.html', 'label' => 'Browse Furniture', 'image' => 'assets/images/categories/cat-furniture.png', 'name' => 'Furniture'],
  ['href' => 'bags-category.html', 'label' => 'Browse Hand Bag', 'image' => 'assets/images/categories/cat-handbags.png', 'name' => 'Hand Bag'],
  ['href' => 'books-category.html', 'label' => 'Browse Books', 'image' => 'assets/images/categories/cat-books.png', 'name' => 'Books'],
  ['href' => 'tech-category.html', 'label' => 'Browse Tech', 'image' => 'assets/images/categories/cat-tech.png', 'name' => 'Tech'],
  ['href' => 'footwear-category.html', 'label' => 'Browse Sneakers', 'image' => 'assets/images/categories/cat-sneakers.png', 'name' => 'Sneakers'],
  ['href' => 'travel-category.html', 'label' => 'Browse Travel', 'image' => 'assets/images/categories/cat-travel.png', 'name' => 'Travel'],
];
foreach ($items as $i): ?>
          <a
            style="
              -webkit-transform: translate3d(0, 0, 0) scale3d(0.8, 0.8, 1)
                rotateX(0) rotateY(0) rotateZ(0) skew(0, 0);
              -moz-transform: translate3d(0, 0, 0) scale3d(0.8, 0.8, 1)
                rotateX(0) rotateY(0) rotateZ(0) skew(0, 0);
              -ms-transform: translate3d(0, 0, 0) scale3d(0.8, 0.8, 1)
                rotateX(0) rotateY(0) rotateZ(0) skew(0, 0);
              transform: translate3d(0, 0, 0) scale3d(0.8, 0.8, 1) rotateX(0)
                rotateY(0) rotateZ(0) skew(0, 0);
            "
            class="shop-category-single-item"
            href="<?= $i['href'] ?>"
            aria-label="<?= $i['label'] ?>"
          >
            <img
              src="<?= $i['image'] ?>"
              loading="lazy"
              alt=""
              class="category-image"
            />
            <h3 class="category-title"><?= $i['name'] ?></h3>
          </a>
<?php endforeach; ?>
