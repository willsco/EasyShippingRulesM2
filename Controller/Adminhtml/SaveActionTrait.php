<?php
/**
 * Copyright © WillSco All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace WillSco\EasyShippingRulesM2\Controller\Adminhtml;

use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;

/**
 * Save flow shared by the admin form Save actions.
 *
 * The using class has a PERSISTOR_KEY constant and a $dataPersistor property.
 */
trait SaveActionTrait
{
    /**
     * Run the save and pick the redirect.
     *
     * After a save: the grid, or the form again with "Save and Continue Edit". After an error: the form
     * with what was typed, or the grid when the entity no longer exists.
     *
     * @param callable $save saves the entity and returns its ID
     * @param array $data posted form data, kept for the form when the save fails
     * @param int $id ID being edited, 0 for a new entity
     * @param Phrase $savedMessage
     * @param Phrase $missingMessage
     * @param Phrase $errorMessage
     * @return Redirect
     */
    private function saveAndRedirect(
        callable $save,
        array $data,
        int $id,
        Phrase $savedMessage,
        Phrase $missingMessage,
        Phrase $errorMessage
    ): Redirect {
        $redirect = $this->resultRedirectFactory->create();
        try {
            $savedId = $save();
            $this->messageManager->addSuccessMessage($savedMessage);
            $this->dataPersistor->clear(self::PERSISTOR_KEY);

            return $this->getRequest()->getParam('back')
                ? $redirect->setPath('*/*/edit', ['id' => $savedId])
                : $redirect->setPath('*/*/');
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage($missingMessage);
            return $redirect->setPath('*/*/');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, $errorMessage);
        }

        $this->persistFormData($data);

        return $id ? $redirect->setPath('*/*/edit', ['id' => $id]) : $redirect->setPath('*/*/new');
    }

    /**
     * Keep the posted data for the form shown after a failed save; a controller may define its own.
     *
     * @param array $data
     * @return void
     */
    protected function persistFormData(array $data): void
    {
        $this->dataPersistor->set(self::PERSISTOR_KEY, $data);
    }
}
