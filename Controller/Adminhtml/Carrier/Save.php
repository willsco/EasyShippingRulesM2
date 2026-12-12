<?php
/**
 * Copyright © WillSco All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace WillSco\EasyShippingRulesM2\Controller\Adminhtml\Carrier;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use WillSco\EasyShippingRulesM2\Api\CarrierRepositoryInterface;
use WillSco\EasyShippingRulesM2\Api\Data\CarrierInterface;
use WillSco\EasyShippingRulesM2\Api\Data\CarrierInterfaceFactory;
use WillSco\EasyShippingRulesM2\Controller\Adminhtml\FormDataTrait;
use WillSco\EasyShippingRulesM2\Controller\Adminhtml\SaveActionTrait;

class Save extends Action implements HttpPostActionInterface
{
    use FormDataTrait;
    use SaveActionTrait;

    public const ADMIN_RESOURCE = 'WillSco_EasyShippingRulesM2::carrier';
    public const PERSISTOR_KEY = 'willsco_esr_carrier';

    /**
     * Initialize dependencies.
     *
     * @param Context $context
     * @param CarrierRepositoryInterface $repository
     * @param CarrierInterfaceFactory $carrierFactory
     * @param DataPersistorInterface $dataPersistor
     */
    public function __construct(
        Context $context,
        private readonly CarrierRepositoryInterface $repository,
        private readonly CarrierInterfaceFactory $carrierFactory,
        protected readonly DataPersistorInterface $dataPersistor
    ) {
        parent::__construct($context);
    }

    /**
     * Execute the action.
     *
     * @return Redirect
     */
    public function execute()
    {
        $data = $this->getRequest()->getPostValue();
        if (!$data) {
            return $this->resultRedirectFactory->create()->setPath('*/*/');
        }

        $id = (int)($data[CarrierInterface::CARRIER_ID] ?? 0);

        return $this->saveAndRedirect(
            fn () => $this->saveCarrier($data, $id)->getId(),
            $data,
            $id,
            __('The carrier has been saved.'),
            __('This carrier no longer exists.'),
            __('Something went wrong while saving the carrier.')
        );
    }

    /**
     * Save the posted carrier.
     *
     * @param array $data
     * @param int $id
     * @return CarrierInterface
     * @throws LocalizedException
     */
    private function saveCarrier(array $data, int $id): CarrierInterface
    {
        $carrier = $id ? $this->repository->getById($id) : $this->carrierFactory->create();
        $carrier->setName($this->toRequiredString($data[CarrierInterface::NAME] ?? '', 'Name'))
            ->setIsActive((bool)($data[CarrierInterface::IS_ACTIVE] ?? true))
            ->setSortOrder((int)($data[CarrierInterface::SORT_ORDER] ?? 0));

        $this->repository->save($carrier);

        return $carrier;
    }
}
