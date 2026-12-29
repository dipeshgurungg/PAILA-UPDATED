<?php
/** The four deals pages. Entry files at the project root (furniture-deals.php, ...) call show(). */
final class DealsController
{
    /** slug => [page title, PailaCatalog deal group, database categories for Product::inCategories()] */
    private const PAGES = [
        'furniture' => ['Furniture Deals', 'Furniture Deals', ['Furniture']],
        'books'     => ['Books & Education Deals', 'Books Deals', ['Books']],
        'fashion'   => ['Fashion Deals', 'Fashion Deals', ['Bags', 'Footwear']],
        'gadgets'   => ['Gadgets Deals', 'Gadgets Deals', ['Tech']],
    ];

    public static function show(string $slug): void
    {
        [$title, $group] = self::PAGES[$slug];
        // Data carried over from the HTML page. The cards on screen currently come from the browser demo
        // catalog (paila-demo-catalog.js), which overrides these lists: remove that override when using the database.
        // This goes into a <script> block unescaped, so encode database rows with
        // json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP) and HTML-escape names in the card script.
        $catalog = rtrim(file_get_contents(__DIR__ . "/../data/deals/$slug.json"));
        $images  = rtrim(file_get_contents(__DIR__ . "/../data/deals/$slug.images.json"));
        require __DIR__ . '/../views/deals/show.php';
    }
}
