<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Block\Adminhtml\System\Config;

use Manatee\BitcoinPayments\Model\Config\FieldAsset;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

final class TestConnection extends Field
{
    protected $_template = 'Manatee_BitcoinPayments::system/config/test_connection.phtml';

    public function __construct(Context $context, array $data = [])
    {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        $this->setData('element', $element);
        $this->setData('asset', FieldAsset::fromElementId((string) $element->getId()));
        return $this->_toHtml();
    }

    public function getTestUrl(): string
    {
        $params = ['asset' => (string) $this->getData('asset')];
        foreach (['website', 'store'] as $scope) {
            $value = (string) $this->getRequest()->getParam($scope, '');
            if ($value !== '') {
                $params[$scope] = $value;
            }
        }

        return $this->getUrl('manatee/config/testConnection', $params);
    }
}
