/**
 * Les textes des pages de famille, lus au build seulement : ils partent dans le
 * HTML de leur page, jamais dans le JavaScript commun. Une famille sans texte
 * garde une page, avec la description du groupe et ses prix.
 *
 * Mêmes affirmations que les textes des soins (migration 0009) : une précaution
 * ou un nombre de séances corrigé là-bas se corrige ici aussi.
 */
export interface FamilyContent {
  /** Titre de la page et de Google, sans « | Arbeauté ». */
  title: string
  /** Sous le titre dans Google : 160 signes au plus. */
  description: string
  intro: string[]
  questions: { question: string; answer: string }[]
}

const PEELING_AND_LASER_CARE =
  'Évitez le soleil et mettez une crème solaire SPF 50 pendant un mois.'

export const familyContent: Record<string, FamilyContent> = {
  'epilation-laser': {
    title: 'Épilation laser à Bulle, femme et homme',
    description:
      'Épilation laser à Bulle : visage, aisselles, maillot, jambes, dos, torse. Prix par zone, nombre de séances, préparation. Réservation en ligne.',
    intro: [
      'L’épilation laser réduit durablement les poils, zone par zone ou sur le corps entier. La repousse devient plus lente et plus fine, et les poils incarnés, souvent dus au rasage, se font rares.',
      'Le laser vise la couleur du poil : il agit sur les poils foncés, pas sur un duvet blond, roux ou blanc. Pour ceux-là, l’institut propose l’épilation électrique, poil par poil.',
    ],
    questions: [
      {
        question: 'Combien de séances faut-il ?',
        answer:
          'Souvent six à huit. Le laser n’agit que sur les poils en train de pousser, et tous ne poussent pas en même temps. Les séances s’espacent de quelques semaines, de six à huit pour les jambes.',
      },
      {
        question: 'Comment me préparer ?',
        answer:
          'Rasez la zone la veille. N’utilisez ni cire ni pince pendant les quatre semaines d’avant : le laser a besoin de la racine. Venez sans bronzage récent.',
      },
      {
        question: 'Est-ce que ça fait mal ?',
        answer:
          'On sent des picotements brefs et chauds, plus marqués au maillot. Arzu s’adapte et fait des pauses.',
      },
      {
        question: 'Quand commencer ?',
        answer:
          'À l’automne, si possible. Il faut éviter le soleil avant et après chaque séance, et l’essentiel sera fait avant l’été.',
      },
      {
        question: 'Est-ce une épilation définitive ?',
        answer:
          'C’est une réduction durable, pas une promesse de zéro poil. Ceux qui reviennent sont plus fins, et une séance d’entretien de temps en temps peut être utile.',
      },
      {
        question: 'Est-ce aussi pour les hommes ?',
        answer:
          'Oui. Le dos et le torse se réservent en ligne, comme les autres zones.',
      },
      {
        question: 'Est-ce possible pour tout le monde ?',
        answer:
          'Non. Enceinte, sous traitement ou avec une peau bronzée, appelez Arzu avant de réserver.',
      },
    ],
  },
  'laser-erbium': {
    title: 'Laser Erbium à Bulle : rides, taches, cicatrices',
    description:
      'Laser Erbium non ablatif à Bulle contre les rides, les taches et les cicatrices d’acné : prix par zone, nombre de séances et suites. Réservation en ligne.',
    intro: [
      'Le laser Erbium non ablatif stimule le renouvellement de la peau sans l’ouvrir. On le choisit pour les rides, les cicatrices d’acné, les taches, les pores visibles ou les vergetures.',
      'Le prix dépend de la surface : une petite zone comme le contour de la bouche, le visage, le visage avec le cou et le décolleté, ou une grande zone comme le ventre.',
    ],
    questions: [
      {
        question: 'Combien de séances faut-il ?',
        answer:
          'Souvent deux à trois, espacées de trois à quatre semaines. Le résultat se voit peu à peu, à mesure que la peau se renouvelle.',
      },
      {
        question: 'À quoi ressemble la peau après ?',
        answer: `Une rougeur et une peau sèche sont habituelles quelques jours. ${PEELING_AND_LASER_CARE}`,
      },
      {
        question: 'Est-ce utile contre l’acné ?',
        answer:
          'Le laser Erbium se choisit pour les cicatrices que l’acné a laissées. Si vous avez encore des boutons, appelez Arzu avant de réserver.',
      },
      {
        question: 'Laser Erbium ou peeling ?',
        answer:
          'Un peeling travaille la surface de la peau avec un acide ; le laser agit plus en profondeur, sans la faire peler autant. Arzu regarde votre peau et vous conseille.',
      },
      {
        question: 'Est-ce le laser qui épile ?',
        answer:
          'Non, c’est un autre appareil. Pour les poils, voyez l’épilation laser.',
      },
      {
        question: 'Est-ce possible pour tout le monde ?',
        answer:
          'Non. Enceinte, sous traitement ou avec une peau qui réagit vite, appelez Arzu avant de réserver.',
      },
    ],
  },
  onglerie: {
    title: 'Onglerie et ongles en gel à Bulle',
    description:
      'Ongles en gel, remplissage, semi-permanent et dépose à Bulle : prix, durées et conseils pour choisir. Réservation en ligne à l’institut Arbeauté.',
    intro: [
      'Pose complète en gel, remplissage, vernis semi-permanent ou dépose : Arzu s’occupe de vos ongles du plus naturel au plus coloré. Vous choisissez la longueur, la forme et la teinte.',
      'Venez avec vos ongles comme ils sont. S’il reste un ancien gel, ajoutez une dépose à votre rendez-vous.',
    ],
    questions: [
      {
        question: 'Gel ou semi-permanent ?',
        answer:
          'Le semi-permanent convient aux ongles déjà solides et tient deux à trois semaines. Pour les rallonger ou les renforcer, choisissez une pose complète en gel.',
      },
      {
        question: 'Quand faire le remplissage ?',
        answer:
          'Toutes les trois à quatre semaines. Plus tard, le gel se décolle et l’ongle risque de casser.',
      },
      {
        question: 'Puis-je retirer le gel moi-même ?',
        answer:
          'Mieux vaut éviter : en l’arrachant, la couche du dessus de l’ongle part avec. Une dépose le retire sans l’abîmer.',
      },
      {
        question: 'Et si ma pose a été faite ailleurs ?',
        answer:
          'C’est possible. Dites-le dans la remarque en réservant, pour qu’Arzu prévoie le temps qu’il faut.',
      },
    ],
  },
  'soins-visage': {
    title: 'Soin du visage et peeling à Bulle',
    description:
      'Soins du visage bio et RHEA, peelings milk, cristal et TCA à Bulle : prix, différences et suites. Réservation en ligne à l’institut Arbeauté.',
    intro: [
      'Deux façons de prendre soin de votre visage à l’institut : un soin complet d’une heure et demie, pour nettoyer la peau et se détendre, ou un peeling d’une demi-heure, pour agir sur le teint, les marques ou les taches.',
      'Arzu regarde votre peau avant de commencer et choisit les produits selon ce qu’elle montre ce jour-là.',
    ],
    questions: [
      {
        question: 'Soin bio ou soin RHEA ?',
        answer:
          'Le soin bio mise sur la douceur et la détente. Le soin RHEA emploie des produits actifs plus ciblés.',
      },
      {
        question: 'Quel peeling choisir ?',
        answer:
          'Le peeling milk est le plus doux et convient à une première fois. Le peeling cristal va plus loin sur les pores et les marques légères. Le TCA est le plus intense, pour les taches, les rides et les cicatrices.',
      },
      {
        question: 'À quoi ressemble la peau après un peeling ?',
        answer: `Elle rosit et pèle un peu après un peeling doux, pendant environ une semaine après un TCA : ne le prévoyez pas juste avant une fête. ${PEELING_AND_LASER_CARE}`,
      },
      {
        question: 'À quelle fréquence revenir ?',
        answer:
          'Pour un soin complet, une fois par mois ou à chaque changement de saison.',
      },
      {
        question: 'Faut-il se préparer ?',
        answer:
          'Venez si possible sans maquillage, et signalez vos allergies en réservant. Pour un peeling, si vous êtes enceinte, sous traitement ou si votre peau réagit vite, appelez d’abord.',
      },
    ],
  },
  'endospheres-therapy': {
    title: 'Endosphères Therapy à Bulle',
    description:
      'Endosphères Therapy à Bulle contre la cellulite, les jambes lourdes et les traits fatigués : corps, visage ou les deux. Prix et réservation en ligne.',
    intro: [
      'Un rouleau de petites sphères masse et vibre sur la peau. Sur le corps, il relance la circulation et le drainage, et raffermit le ventre, les cuisses ou les fesses. Sur le visage, il réveille le teint et redessine l’ovale.',
      'Le soin se fait sans aiguille, et vous reprenez votre journée tout de suite.',
    ],
    questions: [
      {
        question: 'Est-ce douloureux ?',
        answer: 'Non, c’est un massage soutenu.',
      },
      {
        question: 'Combien de séances faut-il ?',
        answer:
          'Il en faut plusieurs, rapprochées, pour un résultat visible sur la cellulite. Sur le visage, une seule donne déjà bonne mine.',
      },
      {
        question: 'Corps, visage ou les deux ?',
        answer:
          'Les deux dans la même séance coûtent moins que les deux soins pris à part, et vous ne venez qu’une fois.',
      },
      {
        question: 'Que faire avant et après ?',
        answer:
          'Buvez bien. Enceinte, ou avec un problème de circulation, appelez avant de réserver.',
      },
    ],
  },
  'sourcils-cils': {
    title: 'Sourcils et cils à Bulle : microblading, teinture',
    description:
      'Microblading, microshading, teinture et rehaussement de cils à Bulle : prix, tenue et différences entre les techniques. Réservation en ligne.',
    intro: [
      'Du plus léger au plus durable : une teinture qui tient quelques semaines, un rehaussement qui recourbe vos propres cils, ou un maquillage semi-permanent des sourcils.',
      'Pour les sourcils, Arzu dessine d’abord la forme sur votre visage. Rien ne commence sans votre accord.',
    ],
    questions: [
      {
        question: 'Microblading ou microshading ?',
        answer:
          'Le microblading imite des poils, trait par trait. Le microshading remplit le sourcil d’un effet poudré et convient mieux aux peaux grasses. La retouche est comprise dans les deux.',
      },
      {
        question: 'Combien de temps ça tient ?',
        answer:
          'Le microblading, en général un à deux ans selon la peau. Le rehaussement de cils, six à huit semaines. Une teinture, trois à quatre semaines.',
      },
      {
        question: 'Faut-il se préparer ?',
        answer:
          'Pour les cils, venez sans maquillage ni lentilles. Pour les sourcils, laissez-les pousser deux semaines : Arzu aura plus de choix pour la forme.',
      },
      {
        question: 'Est-ce possible pour tout le monde ?',
        answer:
          'Pour le microblading et le microshading, appelez d’abord si vous êtes enceinte, sous traitement ou diabétique. Pour une teinture, appelez si vous avez déjà mal réagi à l’une d’elles.',
      },
    ],
  },
  'epilation-au-fil': {
    title: 'Épilation au fil à Bulle',
    description:
      'Épilation au fil des sourcils, de la lèvre ou du visage à Bulle, sans cire ni produit : prix, tenue et préparation. Réservation en ligne.',
    intro: [
      'Un simple fil de coton attrape les poils, même très courts, et dessine une ligne nette. Sans cire ni produit, la technique convient aux peaux sensibles.',
      'Elle sert surtout au visage : sourcils, lèvre, menton, joues et front.',
    ],
    questions: [
      {
        question: 'Combien de temps ça tient ?',
        answer: 'Trois à quatre semaines.',
      },
      {
        question: 'Au fil ou à la cire ?',
        answer:
          'La cire tire la peau et peut l’irriter. Le fil ne prend que le poil, ce qui le rend plus précis pour la forme des sourcils.',
      },
      {
        question: 'Faut-il se préparer ?',
        answer:
          'N’épilez pas vos sourcils pendant deux semaines, et venez sans maquillage.',
      },
      {
        question: 'Et après ?',
        answer:
          'La peau peut rougir une heure ou deux. Évitez le maquillage juste après.',
      },
    ],
  },
}
