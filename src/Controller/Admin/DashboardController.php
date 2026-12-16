<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Analytics\MatomoConfig;
use App\Service\Admin\DashboardStats;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\Font;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\GrayScale;
use EasyCorp\Bundle\EasyAdminBundle\Config\Theme;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly DashboardStats $stats,
        private readonly MatomoConfig $matomo,
        #[Autowire('%app.brand_name%')]
        private readonly string $brandName,
    ) {
    }

    public function index(): Response
    {
        $unreadContacts = $this->stats->unreadContactRequests();

        return $this->render('admin/dashboard.html.twig', [
            'orders_to_ship' => $this->stats->ordersToShip(),
            'orders_pending' => $this->stats->ordersPendingPayment(),
            'revenue_in_cents' => $this->stats->revenueInCents(),
            'products_out_of_stock' => $this->stats->productsOutOfStock(),
            'unread_contacts' => $unreadContacts,
            'latest_orders' => $this->stats->latestOrders(),
            'low_stock_products' => $this->stats->lowStockProducts(),
            'order_crud' => OrderCrudController::class,
            'product_crud' => ProductCrudController::class,
            'contact_crud' => ContactRequestCrudController::class,
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle(\sprintf('%s<small>Administration</small>', htmlspecialchars($this->brandName, \ENT_QUOTES)))
            ->setFaviconPath('images/favicon.svg')
            // Police du système : un nom de police en chaîne ferait charger Bunny Fonts (CDN externe).
            ->setTheme(
                Theme::new()
                    ->primaryColor('#1a1917', '#e8e2d6')
                    ->grays(GrayScale::STONE)
                    ->radius('none')
                    ->font(Font::System),
            );
    }

    public function configureAssets(): Assets
    {
        $assets = Assets::new()
            ->addCssFile('styles/fonts.css')
            ->addCssFile('styles/admin.css')
            // Icônes Tabler (Symfony UX Icons, SVG locaux) à la place de FontAwesome : noms sans préfixe.
            ->useCustomIconSet('tabler');

        // Suivi Matomo (si configuré) : même script que la vitrine, paramètres passés par <meta>.
        if ($this->matomo->isEnabled()) {
            $assets->addHtmlContentToHead($this->matomo->metaTags())->addJsFile('matomo.js');
        }

        return $assets;
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'layout-dashboard');
        yield MenuItem::section('Gestion');
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes', 'receipt');
        yield MenuItem::linkTo(ProductCrudController::class, 'Produits', 'music');
        yield MenuItem::linkTo(StockMovementCrudController::class, 'Mouvements de stock', 'history');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'users');
        $unread = $this->stats->unreadContactRequests();
        yield MenuItem::linkTo(ContactRequestCrudController::class, 'Messages de contact', 'mail')
            ->setBadge($unread > 0 ? $unread : null);
        yield MenuItem::section();
        yield MenuItem::linkToRoute('Retour à la boutique', 'arrow-back-up', 'app_home');
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        // La déconnexion se fait depuis la boutique (formulaire POST protégé par CSRF).
        return parent::configureUserMenu($user)->disableLogoutLink();
    }
}
