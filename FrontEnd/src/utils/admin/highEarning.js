export function highEarningLabel(item, t) {
  return item?.high_earning === true
    ? t('adminUi.cashOut.highEarning', { points: item.earned_points_7d })
    : null
}
