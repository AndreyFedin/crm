<?php

namespace BrokerSB\Tools\Factory\Entity\Smart\Payment;

use Bitrix\Crm\Category\Entity\DealCategoryTable;
use BrokerSB\Logs\Logger;
use BrokerSB\Tools\Entity\Deal;
use BrokerSB\Tools\Factory\Entity\Smart\Factory as Base;

class Factory extends Base
{
    /**
     * Черновики
     * @var array
     */
    public array $draftPayments = [];

    /**
     * Оплаченный платеж: Статус - оплачен
     * Не заполнены никакие поля (Не участвуют в сверке [поле Номер сверки - пусто])
     * @var array
     */
    public array $paidPayments = [];

    /**
     * Оплаченный платеж участвующий в сверке.
     * Не заполнены никакие поля кроме поля Номер сверки
     * @var array
     */
    public array $inDocumentPayments = [];

    /**
     * Оплаченный и согласованный:
     * Комментарий СК и Комментарий Брокера = Согласовано
     * Номер сверки - заполнено и поле номер и дата акта заполнено
     * @var array
     */
    public array $agreedPayments = [];

    /**
     * Оплаченные платежи которые уже учавствовал в сверке
     * Комментарий СК и Комментарий Брокера может быть Не согласовано, Перенос | Не согласовано, Удалить
     * @var array
     */
    public array $participatedPayments = [];

    /**
     * Оплаченные сторнированные платежи
     * Комментарий СК и Комментарий Брокера = Сторно, Согласовано
     * @var array
     */
    public array $stornoPayments = [];

    /**
     * Отмененные платежи
     * @var array
     */
    public array $canceledPayments = [];

    /**
     * Все платежи кроме отмененных системой
     * @var array
     */
    public array $allPayments = [];

    /**
     * @param int $dealId - ID сделки
     */
    public function preparePayments(int $dealId): self
    {
        $this->draftPayments = [];
        $this->paidPayments = [];
        $this->inDocumentPayments = [];
        $this->agreedPayments = [];
        $this->participatedPayments = [];
        $this->stornoPayments = [];
        $this->canceledPayments = [];
        $this->allPayments = [];
        $categoryId = $this->getPaymentCategoryIdByDealId($dealId);
        $payments = $this->getPaymentsByFilter([
            $this->getParentField(\CCrmOwnerType::DealName) => $dealId,
            '!STAGE_ID' => $this->getStageByClearCode('REMOVED', $categoryId)
        ]);

        if ($payments) {
            foreach ($payments as $key => &$payment) {
                $payment['UF_CRM_PARTNER_COMMENT_1'] = $this->formatComments(
                    $payment['UF_CRM_PARTNER_COMMENT_1'] ?: ''
                );
                $payment['UF_CRM_AGENT_COMMENT_1'] = $this->formatComments($payment['UF_CRM_AGENT_COMMENT_1'] ?: '');

                $this->allPayments[$key] = $payment;

                switch ($payment['STAGE_ID']) {
                    case $this->getStageByClearCode('PAID', $categoryId):
                        $this->sortPayedPayments($payment);
                        break;
                    case $this->getStageByClearCode('NEW', $categoryId):
                        $this->draftPayments[$key] = $payment;
                        break;
                    case $this->getStageByClearCode('FAILURE', $categoryId):
                        $this->canceledPayments[$key] = $payment;
                }
            }
            unset($payment);
        }

        return $this;
    }

    /**
     * Функция распределяет платежи по массивам
     * @param $payment
     * @return void
     */
    private function sortPayedPayments($payment): void
    {
        // Для записи согласованных платежей
        if (
            $payment['UF_CRM_PARTNER_COMMENT_1'] == 'согласовано' &&
            $payment['UF_CRM_AGENT_COMMENT_1'] == 'согласовано' &&
            $payment['UF_CRM_ACT_DATE'] &&
            $payment['UF_CRM_ACT_NUMBER'] &&
            $payment['UF_CRM_COLLATION_ID']
        ) {
            $this->agreedPayments[$payment['ID']] = $payment;
            return;
        }
        // Этого условия достаточно для того, чтобы записать в сторнированные
        if ($payment['UF_CRM_PARTNER_COMMENT_1'] == 'сторно') {
            $this->stornoPayments[$payment['ID']] = $payment;
            return;
        }
        // Платежи которые уже были в сверке (см. SCO-4210)
        if (
            $payment['UF_CRM_PARTNER_COMMENT_1'] == 'не согласовано' &&
            $payment['UF_CRM_AGENT_COMMENT_1'] == 'удалить' &&
            $payment['UF_CRM_ACT_DATE'] &&
            $payment['UF_CRM_ACT_NUMBER']
        ) {
            $this->participatedPayments[$payment['ID']] = $payment;
            return;
        }

        // Платежи которые уже были в сверке (см. SCO-4210)
        if (
            $payment['UF_CRM_PARTNER_COMMENT_1'] == 'не согласовано' &&
            $payment['UF_CRM_AGENT_COMMENT_1'] == 'перенос' &&
            !$payment['UF_CRM_ACT_DATE'] &&
            !$payment['UF_CRM_ACT_NUMBER']
        ) {
            $this->participatedPayments[$payment['ID']] = $payment;
            return;
        }

        // Платежи участвующие в сверке
        if (
            $payment['UF_CRM_COLLATION_ID'] &&
            !$payment['UF_CRM_ACT_DATE'] &&
            !$payment['UF_CRM_ACT_NUMBER']
        ) {
            $this->inDocumentPayments[$payment['ID']] = $payment;
            return;
        }

        // во всех остальных случаях платеж просто оплачен
        $this->paidPayments[$payment['ID']] = $payment;
    }

    /**
     * Преобразует комментарий
     * @param string $comment
     * @return string
     */
    private function formatComments(string $comment): string
    {
        return trim(mb_strtolower($comment, 'UTF-8'));
    }

    /**
     * Функция вернет платежи которые могут быть отклонены при расторжении
     * @return array
     */
    public function getCanCancel(): array
    {
        return array_merge(
            $this->draftPayments,
            $this->paidPayments,
            $this->participatedPayments
        );
    }

    /**
     * Функция вернет все платежи, кроме черновиков
     * @return array
     */
    public function getAllPaid(): array
    {
        return array_merge(
            $this->paidPayments,
            $this->inDocumentPayments,
            $this->agreedPayments,
            $this->participatedPayments
        );
    }

    /**
     * Функция вернет платежи, которые нельзя пересчитывать
     * @return array
     */
    public function getCantRecalculate(): array
    {
        return array_merge($this->agreedPayments, $this->stornoPayments);
    }

    /**
     * Сохраняет сопоставление категорий сделок и платежей по коду.
     */
    private function getPaymentCategoryIdByDealId(int $dealId): int
    {
        $dealCategories = [0 => 'INSURANCE'];
        try {
            $categories = DealCategoryTable::getList([
                'cache' => ['ttl' => 86400, 'cache_joins' => true],
            ]);
            while ($category = $categories->fetch()) {
                $dealCategories[$category['ID']] = $category['ORIGIN_ID'];
            }
        } catch (\Exception $e) {
            (new Logger('entity.payment'))->exception($e);
        }

        $dealCategory = Deal::getCategoryByID($dealId);
        foreach ($this->getCategories() as $category) {
            if (($dealCategories[$dealCategory] ?? null) == $category->getCode()) {
                return (int)$category->getId();
            }
        }

        return 0;
    }

    private function getPaymentsByFilter(array $filter): array
    {
        $payments = [];
        try {
            $items = $this->getItems([
                'filter' => $filter,
                'select' => ['*'],
                'order' => ['UF_CRM_INDEX' => 'ASC'],
            ]);
            foreach ($items as $item) {
                $payments[] = $item->getData();
            }
        } catch (\Exception $e) {
            (new Logger('entity.payment'))->exception($e);
        }

        return array_column($payments, null, 'ID');
    }

    public ?string $dictionaryClass = Dictionary::class;

    public function getKafkaTopic(): string
    {
        return 'PAYMENT_EVENTS';
    }

    public function getCode(): string
    {
        return 'PAYMENT';
    }

    function getBeforeAddActions(): array
    {
        return [
            new Action\Before\CalculateSum(),
            new Action\Before\CreateTitle(),
        ];
    }

    function getAfterAddActions(): array
    {
        return [];
    }

    function getBeforeUpdateActions(): array
    {
        return [
            new Action\Before\RequiredFields(),
            new Action\Before\CheckChangeStage(),
            new Action\Before\CheckDealWon(),
            new Action\Before\CheckSum(),
            new Action\Before\CalculateSum(),
            new Action\Before\CheckOnChangeToPaid(),
            new Action\Before\ConfirmingPayment(),
            new Action\Before\CheckComment(),
            new Action\Before\SetDealId(),
        ];
    }

    function getAfterUpdateActions(): array
    {
        return [
            new Action\After\SendDocsToClient(),
            new Action\After\Claim(),
            new Action\After\CoordinationSd(),
            new Action\After\CorpCrmLead(),
            new Action\After\CloseFlowTask(),
            new Action\After\DealToWon(),
            new Action\After\ClosePotential(),
            new Action\After\AddSCCount(),
        ];
    }

    function getBeforeDeleteActions(): array
    {
        return [
            new Action\Before\DeleteConfirming(),
        ];
    }

    function getAfterDeleteActions(): array
    {
        return [];
    }
}
