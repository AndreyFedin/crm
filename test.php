<?php
use Bitrix\Main\Grid\Panel\DefaultValue;

foreach ($arResult['grid']['ACTION_PANEL']['GROUPS'] as &$group) {
$group['ITEMS'] = array_values(
array_filter(
$group['ITEMS'],
static fn(array $item): bool =>
($item['ID'] ?? null) === DefaultValue::EDIT_BUTTON_ID
)
);
}

unset($group);

$arResult['grid']['SHOW_GROUP_DELETE_BUTTON'] = false;
$arResult['grid']['SHOW_SELECT_ALL_RECORDS_CHECKBOX'] = false;
$arResult['grid']['SHOW_GROUP_EDIT_BUTTON'] = false;