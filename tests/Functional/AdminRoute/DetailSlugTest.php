<?php

namespace EasyCorp\Bundle\EasyAdminBundle\Tests\Functional\AdminRoute;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use EasyCorp\Bundle\EasyAdminBundle\Test\AbstractCrudTestCase;
use EasyCorp\Bundle\EasyAdminBundle\Tests\Functional\Apps\DefaultApp\Controller\CategoryCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Tests\Functional\Apps\DefaultApp\Controller\DashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Tests\Functional\Apps\DefaultApp\Controller\DetailSlug\CategoryDetailSlugCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Tests\Functional\Apps\DefaultApp\Controller\DetailSlug\UserDetailSlugCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Tests\Functional\Apps\DefaultApp\Entity\Category;
use EasyCorp\Bundle\EasyAdminBundle\Tests\Functional\Apps\DefaultApp\Factory\CategoryFactory;
use EasyCorp\Bundle\EasyAdminBundle\Tests\Functional\Apps\DefaultApp\Factory\UserFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Router;
use Twig\Environment;

class DetailSlugTest extends AbstractCrudTestCase
{
    protected function getControllerFqcn(): string
    {
        return CategoryDetailSlugCrudController::class;
    }

    protected function getDashboardFqcn(): string
    {
        return DashboardController::class;
    }

    #[TestWith(['category-one', '-category-one'])]
    #[TestWith(['', ''])]
    #[TestWith(['category-2', ''])]
    #[TestWith(['category-2', '', false])]
    public function testNativeDetailLink(string $slug, string $suffix, bool $strictRequirements = true): void
    {
        $category = CategoryFactory::createOne(['name' => 'Category 1', 'slug' => $slug]);
        $id = $category->getId();
        $shortUrl = $this->generateDetailUrl($id);

        $router = self::getContainer()->get('router');
        self::assertInstanceOf(Router::class, $router);
        $routerGenerator = $router->getGenerator();
        self::assertInstanceOf(UrlGenerator::class, $routerGenerator);
        $routerGenerator->setStrictRequirements($strictRequirements);

        $index = $this->client->request('GET', $this->generateIndexUrl());
        self::assertResponseIsSuccessful();
        $link = $index->filter($this->getIndexEntityActionSelector(Action::DETAIL, $id))->link();
        self::assertSame(parse_url($shortUrl, \PHP_URL_PATH).$suffix, parse_url($link->getUri(), \PHP_URL_PATH));

        $this->client->click($link);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main', 'Category 1');
        $this->client->request('GET', $shortUrl);
        self::assertResponseIsSuccessful();
    }

    public function testExplicitSlugAndOtherCrudRoutes(): void
    {
        $category = CategoryFactory::createOne(['name' => 'Category 1', 'slug' => 'category-one']);
        $id = $category->getId();
        $shortUrl = $this->generateDetailUrl($id);
        $generator = self::getContainer()->get(AdminUrlGeneratorInterface::class);
        $explicitUrl = $generator->unsetAll()->setDashboard($this->getDashboardFqcn())->setController($this->getControllerFqcn())
            ->setAction(Action::DETAIL)->setEntityId($id)->set('slug', 'old-category')->generateUrl();
        self::assertSame(parse_url($shortUrl, \PHP_URL_PATH).'-old-category', parse_url($explicitUrl, \PHP_URL_PATH));
        $this->client->request('GET', $explicitUrl);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#main', 'Category 1');
        $routeName = $this->client->getRequest()->attributes->getString('_route');
        $twig = self::getContainer()->get(Environment::class);
        $template = $twig->createTemplate('{{ path(routeName, {entityId: id, slug: slug}) }}');
        self::assertSame(parse_url($shortUrl, \PHP_URL_PATH).'-category-one', $template->render(['routeName' => $routeName, 'id' => $id, 'slug' => 'category-one']));

        $this->client->request('GET', $this->generateDetailUrl($id, controllerFqcn: CategoryCrudController::class));
        self::assertResponseIsSuccessful();
        self::assertStringEndsWith('/'.$id, $this->client->getRequest()->getPathInfo());

        $this->client->request('GET', $this->generateEditFormUrl($id));
        self::assertResponseIsSuccessful();
        self::assertStringEndsWith('/'.$id.'/edit', $this->client->getRequest()->getPathInfo());
    }

    public function testNativeLinkDoesNotInitializeAnUnloadedEntity(): void
    {
        $category = CategoryFactory::createOne(['name' => 'Category 1', 'slug' => 'category-one']);
        $id = $category->getId();
        $shortUrl = $this->generateDetailUrl($id);
        $this->entityManager->clear();

        $proxy = $this->entityManager->getReference(Category::class, $id);
        self::assertTrue($this->entityManager->isUninitializedObject($proxy));
        $entity = new EntityDto(Category::class, $this->entityManager->getClassMetadata(Category::class), entityInstance: $proxy);
        $generator = self::getContainer()->get(AdminUrlGenerator::class);
        $generator->unsetAll()->setDashboard($this->getDashboardFqcn())->setController($this->getControllerFqcn())
            ->setAction(Action::DETAIL)->setEntityId($id);

        self::assertSame($shortUrl, $generator->generateUrlForEntity($entity));
        self::assertTrue($this->entityManager->isUninitializedObject($proxy));
    }

    public function testAssociationLinkUsesTheTargetCrudSlug(): void
    {
        $category = CategoryFactory::createOne(['name' => 'Category 1', 'slug' => 'category-one']);
        $user = UserFactory::createOne(['favoriteCategory' => $category]);
        $targetUrl = $this->generateDetailUrl($category->getId()).'-category-one';
        $userUrl = $this->generateDetailUrl($user->getId(), controllerFqcn: UserDetailSlugCrudController::class);
        $this->entityManager->clear();

        $page = $this->client->request('GET', $userUrl);
        self::assertResponseIsSuccessful();
        $link = $page->selectLink('Category 1')->link();
        self::assertSame(parse_url($targetUrl, \PHP_URL_PATH), parse_url($link->getUri(), \PHP_URL_PATH));
    }
}
