<?php
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Result;
use Bitrix\Main\Error;

/**
 * Проверка попадания даты платежа в период действия договора.
 *
 * @param DateTime $paymentDate Дата платежа
 * @param DateTime $contractStartDate Дата начала договора
 * @param DateTime $contractEndDate Дата окончания договора
 * @return Result
 */
public function checkPaymentDate(
    DateTime $paymentDate,
    DateTime $contractStartDate,
    DateTime $contractEndDate
): Result {
    $result = new Result();

    $payment = $paymentDate->getTimestamp();
    $start = $contractStartDate->getTimestamp();
    $end = $contractEndDate->getTimestamp();

    if ($start > $end) {
        return $result->addError(
            new Error('Некорректный период действия договора')
        );
    }

    if ($payment < $start) {
        return $result->addError(
            new Error('Дата платежа меньше даты начала договора')
        );
    }

    if ($payment > $end) {
        return $result->addError(
            new Error('Дата платежа больше даты окончания договора')
        );
    }

    return $result;
}