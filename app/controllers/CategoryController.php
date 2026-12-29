<?php
/** The six category pages. Entry files at the project root (tech-category.php, ...) call show(). */
final class CategoryController
{
    /** slug => page title, which is also the database category_name */
    private const PAGES = [
        'tech' => 'Tech', 'footwear' => 'Footwear', 'bags' => 'Bags',
        'travel' => 'Travel', 'books' => 'Books', 'furniture' => 'Furniture',
    ];

    public static function show(string $slug): void
    {
        $title = self::PAGES[$slug];
        // Data carried over from the HTML page. The cards on screen currently come from the browser demo
        // catalog (paila-demo-catalog.js), which overrides these lists: remove that override when using the database.
        // This goes into a <script> block unescaped, so encode database rows with
        // json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP) and HTML-escape names in the card script.
        $catalog = rtrim(file_get_contents(__DIR__ . "/../data/categories/$slug.json"));
        $images  = rtrim(file_get_contents(__DIR__ . "/../data/categories/$slug.images.json"));
        require __DIR__ . '/../views/categories/show.php';
    }
}
