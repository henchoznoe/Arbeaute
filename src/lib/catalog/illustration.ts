/** Un dessin au trait par famille de soins (`public/illustrations`). */
const ILLUSTRATIONS: Record<string, string> = {
  'category-laser-erbium': 'laser-erbium',
  'category-onglerie': 'onglerie',
  'category-soins-visage': 'soins-visage',
  'category-endospheres-therapy': 'endospheres',
  'category-sourcils-cils': 'sourcils-cils',
  'category-epilation-au-fil': 'epilation-fil',
  'category-epilation-dielectrique': 'epilation-dielectrique',
  'category-epilation-laser': 'epilation-laser',
  // Créée depuis l'administration : son identifiant n'est pas un nom.
  cmu1hohlv000004lbqm3wwvot: 'soins-corps',
}

/** Une famille ajoutée plus tard reçoit la boucle de fil. */
export const getCategoryIllustration = (categoryId: string): string =>
  `/illustrations/${ILLUSTRATIONS[categoryId] ?? 'defaut'}.svg`
