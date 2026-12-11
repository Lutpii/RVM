import { describe, it, expect } from 'vitest'
import { REWARD_TRANSLATION_FIELDS, rewardTranslationFields, rewardCategoryFormFields } from './rewardTranslations'

describe('rewardTranslationFields', () => {
  it('preserves legacy text on an unrelated edit, sends a numeric FK for a choice and an empty FK for explicit clear', () => {
    expect(rewardCategoryFormFields({ category: ' Lama ', category_id: 'Indonesia', reward_category_id: null })).toEqual({})
    expect(rewardCategoryFormFields({ reward_category_id: 3 })).toEqual({ reward_category_id: '3' })
    expect(rewardCategoryFormFields({ reward_category_id: null, _categoryChanged: true })).toEqual({ reward_category_id: '' })
  })
  it('lists the six optional translation columns', () => {
    expect(REWARD_TRANSLATION_FIELDS).toEqual([
      'name_en', 'name_id', 'description_en', 'description_id', 'category_en', 'category_id',
    ])
  })

  it('trims values and sends an empty string for a blank or missing one', () => {
    // '' is how the admin clears a translation (the backend turns it into null).
    expect(rewardTranslationFields({ name_en: '  GrabFood RM5  ', name_id: null, category_en: '   ' })).toEqual({
      name_en: 'GrabFood RM5', name_id: '', description_en: '', description_id: '', category_en: '', category_id: '',
    })
  })
})
