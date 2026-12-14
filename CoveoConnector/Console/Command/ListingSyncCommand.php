<?php
/**
 * bin/magento coveo:listing:sync [--store=<code>] [--apply]
 * Dry run by default: shows what would change in the Merchandising Hub.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Console\Command;

use Coveo\CoveoConnector\Helper\Config\ListingSyncConfigHelper;
use Coveo\CoveoConnector\Model\Listing\ListingSync;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ListingSyncCommand extends Command
{
    const OPTION_STORE = 'store';
    const OPTION_APPLY = 'apply';

    /**
     * @var ListingSync
     */
    private $sync;

    /**
     * @var ListingSyncConfigHelper
     */
    private $syncConfig;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var State
     */
    private $state;

    /**
     * @param ListingSync $sync
     * @param ListingSyncConfigHelper $syncConfig
     * @param StoreManagerInterface $storeManager
     * @param State $state
     * @param string|null $name
     */
    public function __construct(
        ListingSync $sync,
        ListingSyncConfigHelper $syncConfig,
        StoreManagerInterface $storeManager,
        State $state,
        ?string $name = null
    ) {
        $this->sync = $sync;
        $this->syncConfig = $syncConfig;
        $this->storeManager = $storeManager;
        $this->state = $state;
        parent::__construct($name);
    }

    /**
     * @return void
     */
    protected function configure()
    {
        $this->setName('coveo:listing:sync')
            ->setDescription('Sync Magento categories to Coveo listing pages (Merchandising Hub). Dry run unless --apply.')
            ->addOption(self::OPTION_STORE, 's', InputOption::VALUE_REQUIRED, 'Store view code (default: every store view with the sync enabled)')
            ->addOption(self::OPTION_APPLY, null, InputOption::VALUE_NONE, 'Write the changes to Coveo');
        parent::configure();
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output)
    {
        try {
            $this->state->setAreaCode(Area::AREA_ADMINHTML);
        } catch (LocalizedException $e) {
            // Area already set.
        }

        $apply = (bool)$input->getOption(self::OPTION_APPLY);
        $stores = $this->selectStores($input->getOption(self::OPTION_STORE));
        if (!$stores) {
            $output->writeln('<comment>No store view has listing page sync enabled.</comment>');
            return Command::SUCCESS;
        }

        $failed = false;
        foreach ($stores as $store) {
            $output->writeln(sprintf('<info>Store view %s</info>', $store->getCode()));
            try {
                $plan = $this->sync->plan((int)$store->getId());
                $this->printPlan($output, $plan);
                if ($apply) {
                    $this->sync->apply($plan);
                    $output->writeln('  <info>Applied.</info>');
                }
            } catch (LocalizedException $e) {
                $failed = true;
                $output->writeln('  <error>' . $e->getMessage() . '</error>');
            }
        }
        if (!$apply) {
            $output->writeln('<comment>Dry run. Nothing was sent. Add --apply to write these changes.</comment>');
        }
        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param string|null $code
     * @return \Magento\Store\Api\Data\StoreInterface[]
     */
    private function selectStores(?string $code): array
    {
        if ($code) {
            return [$this->storeManager->getStore($code)];
        }
        return array_values(array_filter($this->storeManager->getStores(), function ($store) {
            return $this->syncConfig->isEnabled($store->getId());
        }));
    }

    /**
     * @param OutputInterface $output
     * @param array $plan
     * @return void
     */
    private function printPlan(OutputInterface $output, array $plan): void
    {
        $output->writeln(sprintf(
            '  create %d, update %d, delete %d, unchanged %d',
            count($plan['create']),
            count($plan['update']),
            count($plan['delete']),
            $plan['unchanged']
        ));
        foreach (['create' => '+', 'update' => '~', 'delete' => '-'] as $key => $sign) {
            foreach ($plan[$key] as $page) {
                $url = $page['patterns'][0]['url'] ?? '';
                $output->writeln('  ' . $sign . ' ' . $page['name'] . ($url ? '  ' . $url : ''));
            }
        }
    }
}
