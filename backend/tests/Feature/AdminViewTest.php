<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesShopData;
use Tests\TestCase;

class AdminViewTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    public function test_admin_view_renders_the_brands_page_and_the_category_selects(): void
    {
        $response = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk();

        $response->assertSee('id="nav-brands"', false)
            ->assertSee("showView('brands')", false)
            ->assertSee('id="view-brands"', false)
            ->assertSee('id="m-brand"', false)
            ->assertSee('id="m-category"', false)
            ->assertSee('id="f-category"', false)
            // The category options are filled by categories.js from /admin/categories, not written by the server.
            ->assertDontSee('<option value="phones">Phones</option>', false)
            ->assertDontSee('<option value="powerbanks">Power Banks</option>', false)
            ->assertDontSee('<option value="Apple">', false);
    }

    public function test_admin_view_renders_the_categories_page(): void
    {
        $response = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk();

        $response->assertSee('id="nav-categories"', false)
            ->assertSee("showView('categories')", false)
            ->assertSee('id="view-categories"', false)
            ->assertSee('id="category-add-name"', false)
            ->assertDontSee('id="category-add-icon"', false)
            ->assertSee('id="categories-tbody"', false)
            ->assertSee('id="categories-empty"', false)
            ->assertSee('id="new-category-box"', false)
            ->assertSee('id="new-category-name"', false)
            ->assertSee('value="__new__">+ Add new category…</option>', false)
            ->assertSee('assets/js/categories.js', false)
            ->assertSeeInOrder([
                'id="view-categories"', '>Icon</th>', '>Category</th>', '>Code</th>', '>Products</th>', '>Status</th>', '>Actions</th>',
            ], false);
    }

    public function test_admin_view_renders_the_brand_switch_and_logo_controls(): void
    {
        $response = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk();

        $response->assertSee('id="brand-add-logo"', false)
            ->assertSee('id="brand-add-preview"', false)
            ->assertSee('id="brand-logo-input"', false)
            ->assertSeeInOrder([
                'id="view-brands"', '>Logo</th>', '>Brand</th>', '>Products</th>', '>Status</th>', '>Actions</th>',
            ], false);
    }

    public function test_admin_view_renders_the_sales_report_page(): void
    {
        $response = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk();

        $response->assertSee('id="nav-report"', false)
            ->assertSee("showView('report')", false)
            ->assertSee('id="view-report"', false)
            ->assertSee('id="report-date"', false)
            ->assertSee('id="report-month"', false)
            ->assertSee('id="report-brand"', false)
            ->assertSee('aria-label="Report brand"', false)
            ->assertSee('<option value="">All brands</option>', false)
            ->assertSee('id="report-days-tbody"', false)
            ->assertSee('id="report-orders-tbody"', false)
            ->assertSee('id="report-products-tbody"', false)
            ->assertSee('id="admin-main"', false)
            ->assertSee('@media print', false)
            ->assertSee('assets/js/sales-report.js', false);
    }

    /**
     * The dark palette lives in its own stylesheet. It must reach the admin dashboard, only for
     * screens (a printed report stays plain black on white), and never the customer pages. How it
     * looks is checked in a real browser (screenshots plus a contrast scan), not here.
     */
    public function test_admin_view_loads_the_dark_theme_for_screens_only(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<link[^>]*href="[^"]*assets/css/admin-dark\.css"[^>]*media="screen"#',
            $html,
            'The dashboard must load admin-dark.css with media="screen" so printing is unaffected.'
        );
        $this->assertFileExists(public_path('assets/css/admin-dark.css'));
    }

    public function test_customer_pages_do_not_load_the_admin_dark_theme(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee('admin-dark.css', false);
        $this->get(route('shop'))->assertOk()->assertDontSee('admin-dark.css', false);
    }

    /**
     * Found in review and confirmed by printing the page in Chrome: in dark mode the page behind the
     * report printed dark grey under near-black text, and the flex/overflow layout is a known way for
     * some browsers to cut a long printout after page one. These rules cannot be proven by a feature
     * test (only that they are present); the real check is a print preview, see the plan's checklist.
     */
    public function test_print_rules_keep_a_long_report_complete_and_readable(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        preg_match('/@media print\s*\{(.*?)\n  \}/s', $html, $matches);
        $this->assertNotEmpty($matches, 'The page should have an @media print block.');
        $print = preg_replace('/\s+/', ' ', $matches[1]);

        foreach ([
            'html, body{',                                    // plain block layout instead of the flex body
            'display:block !important',
            'overflow:visible !important',
            'max-width:none !important',
            '#admin-main, #admin-main main{background:#fff !important;}', // dark mode must not print a dark page
            'backdrop-filter:none !important',
            '#view-report .overflow-hidden, #view-report .overflow-x-auto{overflow:visible !important;}',
            '#view-report tr{break-inside:avoid;}',
            '#view-report thead{display:table-header-group;}', // header row repeats on every printed page
        ] as $rule) {
            $this->assertStringContainsString($rule, $print);
        }
    }

    public function test_an_owners_page_has_the_admins_page_and_shows_the_real_role(): void
    {
        $response = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk();

        $response->assertSee('id="nav-admins"', false)
            ->assertSee("showView('admins')", false)
            ->assertSee('id="view-admins"', false)
            ->assertSee('id="admin-add-name"', false)
            ->assertSee('id="admin-add-email"', false)
            ->assertSee('id="admin-add-password"', false)
            ->assertSee('id="admin-add-password-toggle"', false)
            ->assertSee('id="admins-tbody"', false)
            ->assertSee('assets/js/admins.js', false)
            ->assertSeeInOrder([
                'id="view-admins"', '>Name</th>', '>Email</th>', '>Role</th>', '>Last sign-in</th>', '>Status</th>', '>Actions</th>',
            ], false)
            ->assertSee('id="admin-role">Owner</p>', false)
            ->assertDontSee('Super Admin');
    }

    public function test_a_staff_members_page_has_no_admins_page_and_says_staff(): void
    {
        $response = $this->actingAs($this->makeStaff(), 'admin')->get(route('admin-view'))->assertOk();

        $response->assertSee('id="admin-role">Staff</p>', false)
            ->assertDontSee('Super Admin')
            // Everything else is still there (staff can use every other page).
            ->assertSee('id="nav-products"', false)
            ->assertSee('id="nav-brands"', false)
            ->assertSee('id="nav-categories"', false)
            ->assertSee('id="nav-history"', false)
            ->assertSee('id="nav-report"', false)
            ->assertSee('id="view-brands"', false)
            // The Admins item and page are not even sent to them.
            ->assertDontSee('id="nav-admins"', false)
            ->assertDontSee("showView('admins')", false)
            ->assertDontSee('id="view-admins"', false)
            ->assertDontSee('id="admin-add-email"', false);
    }

    public function test_the_products_page_has_the_brand_filter_and_bulk_restock_above_its_table(): void
    {
        foreach ([$this->makeAdmin(), $this->makeStaff()] as $admin) {
            $this->actingAs($admin, 'admin')->get(route('admin-view'))->assertOk()
                ->assertSeeInOrder([
                    'id="view-products"', 'id="products-brand-filter"', 'onclick="showBulkRestock()"', 'id="products-tbody"', 'id="products-empty-title"',
                ], false)
                ->assertSee('onchange="setBrandFilter(this.value)"', false)
                ->assertSee('aria-label="Filter products by brand"', false)
                // The button says in words that it ignores the brand chosen next to it.
                ->assertSee('title="Sets every out-of-stock product, of every brand, to 20"', false);
        }
    }

    public function test_there_is_no_separate_inventory_page_any_more(): void
    {
        foreach ([$this->makeAdmin(), $this->makeStaff()] as $admin) {
            $this->actingAs($admin, 'admin')->get(route('admin-view'))->assertOk()
                ->assertDontSee('id="nav-inventory"', false)
                ->assertDontSee("showView('inventory')", false)
                ->assertDontSee('id="view-inventory"', false)
                ->assertDontSee('id="inventory-', false)
                ->assertDontSee('Inventory Overview');
        }
    }

    public function test_the_products_badge_has_readable_colours(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<span id="low-stock-badge"[^>]*>~', $html, $tag), 'the badge was not found');
        // White text on the old amber background could not be read once the badge holds words.
        $this->assertStringContainsString('bg-amber-100', $tag[0]);
        $this->assertStringContainsString('text-amber-800', $tag[0]);
        $this->assertStringContainsString('dark:text-amber-200', $tag[0]);
        $this->assertStringNotContainsString('text-white', $tag[0]);
    }

    public function test_the_low_stock_count_sits_on_the_products_menu_item(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()
            // Nothing sits between the Products and Add Products buttons, so the badge is inside the Products one.
            ->assertSeeInOrder(['id="nav-products"', 'id="low-stock-badge"', 'id="nav-add"'], false);
    }

    public function test_the_dashboard_has_a_month_drop_down_three_cards_and_best_sellers(): void
    {
        foreach ([$this->makeAdmin(), $this->makeStaff()] as $admin) {
            $this->actingAs($admin, 'admin')->get(route('admin-view'))->assertOk()
                ->assertSee('>Sales Analytics</h3>', false)
                ->assertDontSee('last 14 days')
                ->assertSeeInOrder([
                    'id="view-dashboard"',
                    'id="sales-month"',
                    '>Orders</span>', 'id="kpi-orders"', 'id="kpi-orders-note"',
                    '>Items sold</span>', 'id="kpi-items"', 'id="kpi-items-note"',
                    '>Average order</span>', 'id="kpi-average"', 'id="kpi-average-note"',
                    'id="best-sellers-title"', '>Product</th>', '>Sold</th>', '>Revenue</th>',
                    'id="best-sellers-tbody"', 'id="best-sellers-empty"', 'id="analytics-unavailable"',
                ], false)
                // The Revenue card and its "more / less than last month" line were replaced by Items sold.
                ->assertDontSee('id="kpi-revenue"', false)
                ->assertDontSee('id="kpi-revenue-change"', false)
                ->assertDontSee('>Revenue</span>', false)
                ->assertSee('aria-label="Sales month"', false)
                ->assertSee('onchange="setDashboardMonth(this.value)"', false);
        }
    }

    public function test_the_old_fourteen_day_chart_is_gone(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')->get(route('admin-view'))->assertOk()
            ->assertDontSee('analytics-chart', false)
            ->assertDontSee('Orders vs Order Value')
            ->assertDontSee('chart.js', false);

        // Nothing sends the 14-day numbers any more.
        $this->actingAs($admin, 'admin')->getJson('/admin/analytics/summary')->assertNotFound();
    }

    public function test_every_admin_has_the_my_password_button_and_window(): void
    {
        foreach ([$this->makeAdmin(), $this->makeStaff()] as $admin) {
            $this->actingAs($admin, 'admin')->get(route('admin-view'))->assertOk()
                ->assertSee('id="mypw-btn"', false)
                ->assertSee('id="mypw-modal"', false)
                ->assertSee('id="mypw-current"', false)
                ->assertSee('id="mypw-new"', false)
                ->assertSee('id="mypw-repeat"', false)
                ->assertSee('id="mypw-error"', false)
                ->assertSee('openMyPassword()', false)
                ->assertSee('assets/js/admins.js', false);
        }
    }

    public function test_each_of_the_three_my_password_boxes_has_its_own_show_button(): void
    {
        foreach ([$this->makeAdmin(), $this->makeStaff()] as $admin) {
            $response = $this->actingAs($admin, 'admin')->get(route('admin-view'))->assertOk();

            // Each button sits right after its own box, so Show on one box never opens another.
            $response->assertSeeInOrder([
                'id="mypw-current"', 'id="mypw-current-toggle"',
                'id="mypw-new"', 'id="mypw-new-toggle"',
                'id="mypw-repeat"', 'id="mypw-repeat-toggle"',
                'id="mypw-error"',
            ], false);

            foreach (['current', 'new', 'repeat'] as $box) {
                $response->assertSee("onclick=\"togglePasswordField('mypw-{$box}', this)\"", false)
                    ->assertSee("aria-controls=\"mypw-{$box}\"", false);
            }
        }
    }

    public function test_an_admin_name_with_markup_is_shown_as_plain_text_in_the_sidebar(): void
    {
        $zed = Admin::create(['name' => '<i>Zed</i>', 'email' => 'zed@example.test', 'password' => 'S3cret-pass!'])->fresh();

        $response = $this->actingAs($zed, 'admin')->get(route('admin-view'))->assertOk();

        $response->assertSee('&lt;i&gt;Zed&lt;/i&gt;', false)->assertDontSee('<i>Zed</i>', false);
    }

    public function test_the_products_table_has_five_focused_columns(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('~id="view-products".*?id="view-add"~s', $html, $section), 'the Products page was not found');
        preg_match_all('~<th\b[^>]*>(.*?)</th>~s', $section[0], $headings);

        $this->assertSame(['Product', 'Price', 'Stock', 'Status', 'Actions'], array_map('trim', $headings[1]));
        $this->assertStringContainsString('<table class="w-full rtable">', $section[0]);
        $this->assertStringContainsString('.rtable', $html, 'the phone card styles are missing');
    }

    public function test_the_admins_and_brands_tables_can_turn_into_cards(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        foreach (['id="view-brands".*?id="view-categories"' => 'brands', 'id="view-admins".*?id="view-history"' => 'admins'] as $pattern => $page) {
            $this->assertSame(1, preg_match('~'.$pattern.'~s', $html, $section), "the {$page} page was not found");
            $this->assertStringContainsString('<table class="w-full rtable">', $section[0], "the {$page} table cannot turn into cards");
        }

        // The owner's row has no actions: on a phone its empty cell must not leave a lonely "Actions" caption.
        $this->assertStringContainsString('.rtable td:empty', $html);
    }

    public function test_the_top_bar_button_is_page_specific(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<!-- Top bar -->.*?<main~s', $html, $bar), 'the top bar was not found');
        $this->assertStringContainsString('id="header-action"', $bar[0]);
        $this->assertStringContainsString('onclick="runHeaderAction()"', $bar[0]);
        $this->assertStringContainsString('id="header-action-label"', $bar[0]);
        $this->assertStringNotContainsString('Add Product', $bar[0], 'the top bar still has the fixed Add Product button');
        $this->assertStringNotContainsString("showView('add')", $bar[0]);
    }

    /** The words of the sidebar menu, in order, with every tag stripped. */
    private function sidebarWords(string $html): string
    {
        $this->assertSame(1, preg_match('~<!-- Nav -->.*?</nav>~s', $html, $nav), 'the sidebar menu was not found');

        return trim(preg_replace('~\s+~', ' ', strip_tags($nav[0])));
    }

    public function test_the_sidebar_is_grouped_and_labelled(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        $this->assertSame(
            'Overview Dashboard View shop Catalog Products Add product Brands Categories Sales Orders Sales report Inbox Messages Team Admins',
            $this->sidebarWords($html)
        );
        // Everything the page's script and the other tests rely on is still where it was.
        foreach (['dashboard', 'products', 'add', 'brands', 'categories', 'admins', 'messages', 'history', 'report'] as $view) {
            $this->assertStringContainsString("id=\"nav-{$view}\"", $html);
            $this->assertStringContainsString("onclick=\"showView('{$view}')\"", $html);
        }
        // The current section gets a purple edge as well as the dark fill.
        $this->assertMatchesRegularExpression('~\.nav-item\.active\s*\{[^}]*inset 3px 0 0~', $html);
        // Five headings and a taller bottom block must not push the last items out of view on a laptop screen.
        $this->assertMatchesRegularExpression('~#sidebar \.nav-item\s*\{[^}]*padding-top:\s*0\.5rem~', $html);
        // On a short window (a 768 px laptop) the rows shrink further, so the menu does not need scrolling.
        $this->assertMatchesRegularExpression('~@media \(max-height: 830px\)\s*\{[^@]*#sidebar \.nav-item[^@]*\.sidebar-foot~s', $html);
        $this->assertStringContainsString('class="sidebar-foot ', $html);
    }

    public function test_my_password_and_log_out_are_labelled_buttons(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        // Words you can read, not only a tooltip on an icon.
        $this->assertMatchesRegularExpression('~<button[^>]*id="mypw-btn"[^>]*onclick="openMyPassword\(\)"[^>]*>.*?My password.*?</button>~s', $html);
        $this->assertMatchesRegularExpression('~<form method="POST" action="'.preg_quote(route('admin-logout'), '~').'">.*?Log out.*?</form>~s', $html);
    }

    public function test_staff_see_no_team_heading(): void
    {
        $html = $this->actingAs($this->makeStaff(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        $this->assertSame(
            'Overview Dashboard View shop Catalog Products Add product Brands Categories Sales Orders Sales report Inbox Messages',
            $this->sidebarWords($html)
        );
        $this->assertStringNotContainsString('id="nav-admins"', $html);
    }

    public function test_the_search_box_is_not_forced_visible_by_a_wide_screen_class(): void
    {
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<div id="topbar-search"[^>]*>~', $html, $tag), 'the search box was not found');
        // "md:flex" would keep it on screen on every page of a wide window, whatever the script hides.
        $this->assertStringNotContainsString('md:flex', $tag[0]);
        $this->assertMatchesRegularExpression('~class="[^"]*\bhidden\b~', $tag[0], 'the box starts hidden (the Dashboard has no search)');
        $this->assertStringContainsString('id="table-search"', $html);

        // The hints are long ("Search products, brands, categories…"), so the field is wide enough to show them.
        $this->assertSame(1, preg_match('~<input id="table-search"[^>]*>~', $html, $input));
        $this->assertStringContainsString('lg:w-64', $input[0]);
    }

    public function test_the_old_product_delete_pop_up_is_gone(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()
            ->assertDontSee('id="delete-modal"', false)
            ->assertDontSee('confirmDelete()', false)
            ->assertDontSee('closeDeleteModal()', false);
    }

    public function test_admin_view_has_the_shared_confirmation_dialog(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin')->get(route('admin-view'))->assertOk()
            ->assertSee('id="confirm-modal"', false)
            ->assertSee('id="confirm-body"', false)
            ->assertSee('aria-modal="true"', false)
            ->assertSee('aria-labelledby="confirm-title"', false);
    }
}
