<?php
/**
 * Copyright © WillSco All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace WillSco\EasyShippingRulesM2\Controller\Adminhtml\Custommethod;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use WillSco\EasyShippingRulesM2\Api\CustomMethodRepositoryInterface;
use WillSco\EasyShippingRulesM2\Api\Data\CustomMethodInterface;
use WillSco\EasyShippingRulesM2\Api\Data\CustomMethodInterfaceFactory;
use WillSco\EasyShippingRulesM2\Controller\Adminhtml\FormDataTrait;
use WillSco\EasyShippingRulesM2\Controller\Adminhtml\SaveActionTrait;
use WillSco\EasyShippingRulesM2\Model\Source\CalculationType;

class Save extends Action implements HttpPostActionInterface
{
    use FormDataTrait;
    use SaveActionTrait;

    public const ADMIN_RESOURCE = 'WillSco_EasyShippingRulesM2::custom_method';
    public const PERSISTOR_KEY = 'willsco_esr_custom_method';

    /**
     * Initialize dependencies.
     *
     * @param Context $context
     * @param CustomMethodRepositoryInterface $repository
     * @param CustomMethodInterfaceFactory $methodFactory
     * @param DataPersistorInterface $dataPersistor
     * @param CalculationType $calculationTypeSource
     */
    public function __construct(
        Context $context,
        private readonly CustomMethodRepositoryInterface $repository,
        private readonly CustomMethodInterfaceFactory $methodFactory,
        protected readonly DataPersistorInterface $dataPersistor,
        private readonly CalculationType $calculationTypeSource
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

        $id = (int)($data[CustomMethodInterface::METHOD_ID] ?? 0);

        return $this->saveAndRedirect(
            fn () => $this->saveMethod($data, $id)->getId(),
            $data,
            $id,
            __('The custom method has been saved.'),
            __('This custom method no longer exists.'),
            __('Something went wrong while saving the custom method.')
        );
    }

    /**
     * Save the posted custom method.
     *
     * @param array $data
     * @param int $id
     * @return CustomMethodInterface
     * @throws LocalizedException
     */
    private function saveMethod(array $data, int $id): CustomMethodInterface
    {
        $method = $id ? $this->repository->getById($id) : $this->methodFactory->create();
        $carrierIds = $this->toIdList($data[CustomMethodInterface::CARRIER_IDS] ?? []);
        if (!$carrierIds) {
            throw new LocalizedException(__('"%1" is required.', __('Carriers')));
        }

        $method->setCarrierIds($carrierIds)
            ->setName($this->toRequiredString($data[CustomMethodInterface::NAME] ?? '', 'Name'))
            ->setIsActive((bool)($data[CustomMethodInterface::IS_ACTIVE] ?? true))
            ->setCalculationType($this->toOption(
                $data[CustomMethodInterface::CALCULATION_TYPE] ?? '',
                $this->calculationTypeSource,
                'Calculation Type'
            ))
            ->setAmount($this->toNullableFloat($data[CustomMethodInterface::AMOUNT] ?? null))
            ->setStoreIds($this->toStoreIds($data[CustomMethodInterface::STORE_IDS] ?? []))
            ->setRuleIds($this->toIdList($data[CustomMethodInterface::RULE_IDS] ?? []));
        if (!$method->getRuleIds()
            && $method->getCalculationType() !== CustomMethodInterface::CALCULATION_RATE_TABLE
        ) {
            throw new LocalizedException(__('"%1" is required.', __('Rules')));
        }

        $this->repository->save($method);

        return $method;
    }
}
