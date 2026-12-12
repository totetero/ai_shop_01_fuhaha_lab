<?php

namespace Plugin\FuhahaSetup;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\BaseInfo;
use Eccube\Entity\Category;
use Eccube\Entity\ClassName;
use Eccube\Entity\Master\ProductStatus;
use Eccube\Entity\Master\SaleType;
use Eccube\Entity\News;
use Eccube\Entity\Product;
use Eccube\Entity\ProductCategory;
use Eccube\Entity\ProductClass;
use Eccube\Entity\ProductImage;
use Eccube\Entity\ProductStock;
use Eccube\Plugin\AbstractPluginManager;
use Psr\Container\ContainerInterface;

/**
 * ショップの初期データを整える。
 *
 * プラグインを有効にするたびに実行する。何度実行しても同じ状態になるように、
 * 「サンプルのままなら片付ける」「まだ無ければ作る」だけを行い、
 * 管理画面で手を入れたデータは上書きしない。
 *
 * 受注は消さない。本番で本物の注文を消す事故を防ぐため、
 * 注文やカートから参照されているサンプル商品は、削除せず非公開にする。
 */
class PluginManager extends AbstractPluginManager
{
    /** EC-CUBE をインストールしたときの店名。これのままなら下の店名に変える */
    private const INSTALL_SHOP_NAME = 'EC-CUBE SHOP';

    private const SHOP_NAME = 'fuhaha lab';

    /** インストール時のサンプル商品（商品名 => 規格の商品コードのどれか） */
    private const SAMPLE_PRODUCTS = [
        '彩のジェラートCUBE' => ['cube-01', 'cube-02', 'cube-03', 'cube-04', 'cube-05', 'cube-06', 'cube-07', 'cube-08', 'cube-09'],
        'チェリーアイスサンド' => ['sand-01'],
    ];

    /** インストール時のサンプルカテゴリ。商品も子カテゴリも無くなったものだけ消す */
    private const SAMPLE_CATEGORIES = ['CUBE', '彩のデザート', 'ジェラート', 'フルーツ', 'アイスサンド', '新入荷'];

    /** インストール時のサンプル規格（管理名） */
    private const SAMPLE_CLASS_NAMES = ['CUBE用味', 'CUBE用サイズ'];

    private const SAMPLE_NEWS_TITLE = 'サイトオープンいたしました!';

    /** 作るカテゴリ（上から順に並べる） */
    private const CATEGORIES = ['AI旅猫電車', 'AI運命のキノコ'];

    /**
     * 作る商品。商品コードで登録済みかを判断する。
     * 価格と在庫は仮の値。実際に売る前に管理画面で直す。
     */
    private const PRODUCTS = [
        [
            'code' => 'sticker-cat-train',
            'name' => 'AI旅猫電車 ロゴステッカー',
            'category' => 'AI旅猫電車',
            'image' => 'sticker_cat_train.png',
            'price' => 500,
            'stock' => 10,
            'description_list' => 'YouTube チャンネル「AI旅猫電車」のロゴステッカーです。',
            'description_detail' => "YouTube チャンネル「AI旅猫電車」のロゴをステッカーにしました。\n猫の電車に乗った旅猫が、日本のローカル線を旅して、降りた街の名物グルメを食べるチャンネルです。",
        ],
        [
            'code' => 'sticker-mushroom',
            'name' => 'AI運命のキノコ ロゴステッカー',
            'category' => 'AI運命のキノコ',
            'image' => 'sticker_mushroom.png',
            'price' => 500,
            'stock' => 10,
            'description_list' => 'YouTube チャンネル「AI運命のキノコ」のロゴステッカーです。',
            'description_detail' => "YouTube チャンネル「AI運命のキノコ」のロゴをステッカーにしました。\n森の動物たちが、2 つのキノコのどちらかを食べて変身し、戦うチャンネルです。",
        ],
    ];

    public function enable(array $meta, ContainerInterface $container)
    {
        /** @var EntityManagerInterface $em */
        $em = $container->get('doctrine')->getManager();
        $conn = $em->getConnection();

        $conn->beginTransaction();
        try {
            $this->renameShop($em);
            $this->removeSampleProducts($em, $conn);
            $this->removeSampleCategories($em, $conn);
            $this->removeSampleClassNames($em, $conn);
            $this->removeSampleNews($em);
            $this->useAutoNewItemBlock($conn);
            $categories = $this->createCategories($em);
            $this->createProducts($em, $conn, $categories);
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }
    }

    private function renameShop(EntityManagerInterface $em): void
    {
        $BaseInfo = $em->getRepository(BaseInfo::class)->find(1);
        if ($BaseInfo && $BaseInfo->getShopName() === self::INSTALL_SHOP_NAME) {
            $BaseInfo->setShopName(self::SHOP_NAME);
            $em->flush();
        }
    }

    private function removeSampleProducts(EntityManagerInterface $em, Connection $conn): void
    {
        $Hidden = $em->find(ProductStatus::class, ProductStatus::DISPLAY_HIDE);

        foreach (self::SAMPLE_PRODUCTS as $name => $codes) {
            foreach ($em->getRepository(Product::class)->findBy(['name' => $name]) as $Product) {
                // 名前が同じでも、サンプルの商品コードを持たないものは独自の商品なので触らない
                $isSample = false;
                foreach ($Product->getProductClasses() as $ProductClass) {
                    if (in_array($ProductClass->getCode(), $codes, true)) {
                        $isSample = true;
                    }
                }
                if (!$isSample) {
                    continue;
                }

                if ($this->isReferenced($conn, $Product)) {
                    $Product->setStatus($Hidden);
                } else {
                    $em->remove($Product);
                }
                $em->flush();
            }
        }
    }

    /** 注文・カートから参照されている商品は消せない（消すと注文の記録が壊れる） */
    private function isReferenced(Connection $conn, Product $Product): bool
    {
        $orders = $conn->fetchOne(
            'SELECT COUNT(*) FROM dtb_order_item WHERE product_id = ?',
            [$Product->getId()]
        );
        $carts = $conn->fetchOne(
            'SELECT COUNT(*) FROM dtb_cart_item ci JOIN dtb_product_class pc ON ci.product_class_id = pc.id WHERE pc.product_id = ?',
            [$Product->getId()]
        );

        return $orders > 0 || $carts > 0;
    }

    private function removeSampleCategories(EntityManagerInterface $em, Connection $conn): void
    {
        $Categories = $em->getRepository(Category::class)->findBy(
            ['name' => self::SAMPLE_CATEGORIES],
            ['hierarchy' => 'DESC'] // 子カテゴリから消す
        );
        foreach ($Categories as $Category) {
            $products = $conn->fetchOne(
                'SELECT COUNT(*) FROM dtb_product_category WHERE category_id = ?',
                [$Category->getId()]
            );
            $children = $conn->fetchOne(
                'SELECT COUNT(*) FROM dtb_category WHERE parent_category_id = ?',
                [$Category->getId()]
            );
            if ($products > 0 || $children > 0) {
                continue;
            }
            $em->remove($Category);
            $em->flush();
        }
    }

    private function removeSampleClassNames(EntityManagerInterface $em, Connection $conn): void
    {
        $ClassNames = $em->getRepository(ClassName::class)->findBy(['backend_name' => self::SAMPLE_CLASS_NAMES]);
        foreach ($ClassNames as $ClassName) {
            $used = $conn->fetchOne(
                'SELECT COUNT(*) FROM dtb_product_class pc
                   JOIN dtb_class_category cc ON cc.id IN (pc.class_category_id1, pc.class_category_id2)
                  WHERE cc.class_name_id = ?',
                [$ClassName->getId()]
            );
            if ($used > 0) {
                continue;
            }
            foreach ($ClassName->getClassCategories() as $ClassCategory) {
                $em->remove($ClassCategory);
            }
            $em->remove($ClassName);
            $em->flush();
        }
    }

    private function removeSampleNews(EntityManagerInterface $em): void
    {
        foreach ($em->getRepository(News::class)->findBy(['title' => self::SAMPLE_NEWS_TITLE]) as $News) {
            $em->remove($News);
        }
        $em->flush();
    }

    /**
     * トップページの「新着商品」ブロックは、商品名と価格をテンプレートに直接書いた見本で、
     * 登録した商品を表示しない。登録した商品を新しい順に出す「新着商品（自動取得）」に置き換える。
     */
    private function useAutoNewItemBlock(Connection $conn): void
    {
        $manual = $conn->fetchOne("SELECT id FROM dtb_block WHERE file_name = 'new_item' AND device_type_id = 10");
        $auto = $conn->fetchOne("SELECT id FROM dtb_block WHERE file_name = 'auto_new_item' AND device_type_id = 10");
        if (!$manual || !$auto) {
            return;
        }
        // 自動取得のブロックがまだ置かれていないレイアウトだけ置き換える
        $conn->executeStatement(
            'UPDATE dtb_block_position SET block_id = ?
              WHERE block_id = ?
                AND layout_id NOT IN (SELECT layout_id FROM (SELECT layout_id FROM dtb_block_position WHERE block_id = ?) t)',
            [$auto, $manual, $auto]
        );
    }

    /**
     * @return array<string, Category> カテゴリ名 => カテゴリ
     */
    private function createCategories(EntityManagerInterface $em): array
    {
        $repository = $em->getRepository(Category::class);
        $result = [];
        // 標準の採番では後から作ったカテゴリが上に並ぶので、下に並べるものから作る
        foreach (array_reverse(self::CATEGORIES) as $name) {
            $Category = $repository->findOneBy(['name' => $name, 'Parent' => null]);
            if (!$Category) {
                $Category = new Category();
                $Category->setName($name);
                $Category->setHierarchy(1);
                // 並び順の採番は標準のリポジトリに任せる（管理画面で作ったときと同じ）
                $repository->save($Category);
            }
            $result[$name] = $Category;
        }

        return $result;
    }

    /**
     * @param array<string, Category> $categories
     */
    private function createProducts(EntityManagerInterface $em, Connection $conn, array $categories): void
    {
        $Public = $em->find(ProductStatus::class, ProductStatus::DISPLAY_SHOW);
        $SaleType = $em->find(SaleType::class, SaleType::SALE_TYPE_NORMAL);
        $saveImageDir = __DIR__.'/../../../html/upload/save_image';

        foreach (self::PRODUCTS as $def) {
            $exists = $conn->fetchOne('SELECT COUNT(*) FROM dtb_product_class WHERE product_code = ?', [$def['code']]);
            if ($exists > 0) {
                continue;
            }

            $Product = new Product();
            $Product
                ->setName($def['name'])
                ->setDescriptionList($def['description_list'])
                ->setDescriptionDetail($def['description_detail'])
                ->setStatus($Public);
            $em->persist($Product);

            $ProductClass = new ProductClass();
            $ProductClass
                ->setProduct($Product)
                ->setSaleType($SaleType)
                ->setCode($def['code'])
                ->setPrice02($def['price'])
                ->setStock($def['stock'])
                ->setStockUnlimited(false)
                ->setVisible(true)
                ->setCurrencyCode('JPY');
            $Product->addProductClass($ProductClass);
            $em->persist($ProductClass);

            $ProductStock = new ProductStock();
            $ProductStock->setProductClass($ProductClass)->setStock($def['stock']);
            $ProductClass->setProductStock($ProductStock);
            $em->persist($ProductStock);

            // 商品画像は EC-CUBE の保存先へコピーする（同名のファイルがあれば上書きしない）
            $fileName = 'fuhaha_'.$def['image'];
            if (!file_exists($saveImageDir.'/'.$fileName)) {
                if (!copy(__DIR__.'/Resource/image/'.$def['image'], $saveImageDir.'/'.$fileName)) {
                    throw new \RuntimeException('商品画像をコピーできません: '.$def['image']);
                }
            }
            $ProductImage = new ProductImage();
            $ProductImage->setProduct($Product)->setFileName($fileName)->setSortNo(1);
            $Product->addProductImage($ProductImage);
            $em->persist($ProductImage);

            // カテゴリとのつながりは商品の ID が要るので、先に保存する
            $em->flush();

            $Category = $categories[$def['category']];
            $ProductCategory = new ProductCategory();
            $ProductCategory
                ->setProduct($Product)
                ->setProductId($Product->getId())
                ->setCategory($Category)
                ->setCategoryId($Category->getId());
            $Product->addProductCategory($ProductCategory);
            $em->persist($ProductCategory);
            $em->flush();
        }
    }
}
