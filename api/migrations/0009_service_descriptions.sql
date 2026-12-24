-- Textes des soins, relus le 24.12.2026. Chaque ordre ne remplace que le texte

-- connu ce jour-là : une description changée depuis dans l'administration reste.

UPDATE service SET description = 'Le laser Erbium non ablatif lisse une petite zone sans ouvrir la peau : rides du contour de la bouche, cicatrice d’acné, taches sur les mains, menton.

Combien de séances ? Souvent deux à trois, espacées de trois à quatre semaines. La peau se renouvelle peu à peu, le résultat se voit donc progressivement.

Après la séance : évitez le soleil et mettez une crème solaire SPF 50 pendant un mois. Enceinte, sous traitement ou peau qui réagit vite ? Appelez Arzu avant de réserver.'
 WHERE slug = 'laser-erbium-petite-zone' AND COALESCE(description, '') = 'Rides localisées, cicatrices, mains, lèvres, autour de la bouche ou menton. Les résultats apparaissent progressivement, généralement après 2 à 3 séances espacées de 3 à 4 semaines.';

UPDATE service SET description = 'Un laser visage qui agit sur les rides, les cicatrices d’acné, les pores et les taches, sans chirurgie. Le laser Erbium non ablatif stimule le renouvellement de la peau sans l’ouvrir.

Combien de séances ? Souvent deux à trois, espacées de trois à quatre semaines. Le grain de peau s’affine de séance en séance.

Après la séance : rougeur et peau sèche sont habituelles quelques jours. Ensuite, évitez le soleil et mettez une crème solaire SPF 50 pendant un mois. Enceinte, sous traitement ou peau qui réagit vite ? Appelez Arzu avant de réserver.'
 WHERE slug = 'laser-erbium-visage' AND COALESCE(description, '') = 'Les résultats apparaissent progressivement, généralement après 2 à 3 séances espacées de 3 à 4 semaines.';

UPDATE service SET description = 'Le laser Erbium non ablatif pour une grande surface : ventre, fesses, dos ou décolleté. Il vise les vergetures, les cicatrices, les taches et une peau qui manque de fermeté.

Combien de séances ? Souvent deux à trois, espacées de trois à quatre semaines. Arzu définit la zone avec vous avant de commencer.

Après la séance : évitez le soleil et mettez une crème solaire SPF 50 pendant un mois. Enceinte, sous traitement ou peau qui réagit vite ? Appelez Arzu avant de réserver.'
 WHERE slug = 'laser-erbium-grande-zone' AND COALESCE(description, '') = 'Relissage global, taches, rides profondes, ventre ou fesses. Les résultats apparaissent progressivement, généralement après 2 à 3 séances espacées de 3 à 4 semaines.';

UPDATE service SET description = 'Le visage, le cou et le décolleté traités ensemble au laser Erbium, pour un résultat uniforme. Ce sont les trois zones que le soleil marque le plus : rides, taches, peau relâchée.

Combien de séances ? Souvent deux à trois, espacées de trois à quatre semaines. Un forfait de cinq séances existe aussi.

Après la séance : évitez le soleil et mettez une crème solaire SPF 50 pendant un mois. Enceinte, sous traitement ou peau qui réagit vite ? Appelez Arzu avant de réserver.'
 WHERE slug = 'laser-erbium-visage-cou-decollete' AND COALESCE(description, '') = 'Les résultats apparaissent progressivement, généralement après 2 à 3 séances espacées de 3 à 4 semaines.';

UPDATE service SET description = 'Une pose complète d’ongles en gel, sur vos ongles naturels ou avec rallongement. Vous choisissez la longueur, la forme et la couleur : naturel, french ou coloré.

Combien de temps tient le gel ? Trois à quatre semaines. Ensuite, un remplissage suffit, sans refaire toute la pose.

Venez avec vos ongles comme ils sont, Arzu les prépare. Un ancien gel à retirer ? Ajoutez une dépose.'
 WHERE slug = 'onglerie-pose-complete' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Le remplissage gel comble la repousse à la base de l’ongle, reprend la forme et change la couleur si vous en avez envie.

Quand le faire ? Toutes les trois à quatre semaines. Plus tard, le gel se décolle et l’ongle risque de casser.

Un ongle cassé, ou une pose faite ailleurs ? Dites-le dans la remarque en réservant.'
 WHERE slug = 'onglerie-remplissage' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Le vernis semi-permanent garde vos ongles brillants deux à trois semaines, sans s’écailler. Il se pose sur l’ongle naturel, sans rallongement, et sèche sous lampe : vous repartez les ongles secs.

Semi-permanent ou gel ? Le semi-permanent convient aux ongles déjà solides. Pour les rallonger ou les renforcer, choisissez une pose complète.'
 WHERE slug = 'onglerie-semi-permanent' AND COALESCE(description, '') = '';

UPDATE service SET description = 'La dépose retire votre gel ou votre semi-permanent sans abîmer l’ongle. Arzu enlève la matière, lime et soigne vos ongles, qui repartent propres et courts.

Pourquoi ne pas l’arracher soi-même ? La couche du dessus part avec, et l’ongle reste fin et cassant pendant des semaines.'
 WHERE slug = 'onglerie-depose' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Un soin du visage bio d’une heure et demie, pour nettoyer la peau en profondeur et prendre du temps pour vous. Arzu regarde votre peau, puis choisit des produits bio adaptés : sèche, mixte, sensible ou terne.

À quelle fréquence ? Une fois par mois ou à chaque changement de saison.

Venez si possible sans maquillage. Une allergie ? Dites-le en réservant.'
 WHERE slug = 'soin-visage-bio' AND COALESCE(description, '') = 'Découvrez notre soin du visage exclusif, utilisant des produits bio pour une expérience naturelle et apaisante.';

UPDATE service SET description = 'Le soin visage RHEA est un soin professionnel d’une heure et demie, adapté à ce que votre peau montre ce jour-là : manque d’éclat, déshydratation, premières rides ou imperfections.

Bio ou RHEA ? Le soin bio mise sur la douceur et la détente ; le soin RHEA, sur des produits actifs plus ciblés. Arzu vous conseille si vous hésitez.

Venez si possible sans maquillage. Une allergie ? Dites-le en réservant.'
 WHERE slug = 'soin-visage-rhea' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Le peeling milk est un peeling doux du visage : il ravive un teint terne, affine le grain de peau et convient bien à un premier peeling.

Et après ? La peau peut rosir et pelucher légèrement deux ou trois jours. Ensuite, évitez le soleil et mettez une crème solaire SPF 50 pendant un mois.

Enceinte, sous traitement ou peau qui réagit vite ? Appelez Arzu avant de réserver.'
 WHERE slug = 'peeling-milk' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Le peeling cristal lisse la peau et unifie le teint. On le choisit pour des pores visibles, des marques légères ou un grain de peau irrégulier, quand un peeling doux ne suffit plus.

Et après ? La peau peut rougir et peler quelques jours. Ensuite, évitez le soleil et mettez une crème solaire SPF 50 pendant un mois.

Enceinte, sous traitement ou peau qui réagit vite ? Appelez Arzu avant de réserver.'
 WHERE slug = 'peeling-cristal' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Le peeling TCA, à l’acide trichloracétique, est le plus intense des trois peelings de l’institut. Il vise les taches, les rides et les cicatrices d’acné.

Et après ? La peau pèle pendant environ une semaine : ne le prévoyez pas juste avant une fête. Ensuite, évitez le soleil et mettez une crème solaire SPF 50 pendant un mois. L’automne et l’hiver sont les meilleures saisons.

Enceinte, sous traitement ou peau qui réagit vite ? Appelez Arzu avant de réserver.'
 WHERE slug = 'peeling-tca' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Un soin lifting du visage sans aiguille : de petites sphères roulent et vibrent sur la peau pour la raffermir, la drainer et réveiller le teint. L’appareil Eva d’Endosphères exfolie, puis aide les actifs à pénétrer.

Pour qui ? Traits fatigués, poches, ovale moins net. Le soin est agréable et vous reprenez votre journée tout de suite.

Combien de séances ? Une seule donne bonne mine ; plusieurs, rapprochées, donnent un résultat plus durable.'
 WHERE slug = 'endospheres-visage' AND COALESCE(description, '') = 'Eva by Endospheres® est un traitement conçu pour les soins du visage. Ses trois dispositifs réalisent chaque phase, de l’exfoliation à la répartition profonde des nutriments.';

UPDATE service SET description = 'Les Endosphères contre la cellulite et les jambes lourdes : un rouleau de sphères masse et vibre sur la peau, relance la circulation et le drainage, et raffermit le ventre, les cuisses ou les fesses.

Est-ce douloureux ? Non, c’est un massage soutenu, sans aiguille et sans arrêt de vos activités.

Combien de séances ? Il en faut plusieurs, rapprochées, pour un résultat visible. Buvez bien avant et après. Enceinte, ou un problème de circulation ? Appelez avant de réserver.'
 WHERE slug = 'endospheres-corps' AND COALESCE(description, '') = 'La philosophie du traitement Endospheres® est celle d’une beauté qui part de l’intérieur de l’organisme, sans les effets artificiels de méthodes plus invasives.';

UPDATE service SET description = 'Le corps et le visage dans la même séance d’Endosphères : cellulite, jambes lourdes et peau relâchée d’un côté, traits fatigués et ovale du visage de l’autre.

En un peu plus d’une heure, vous gagnez du temps par rapport à deux rendez-vous séparés, et vous payez moins que les deux soins pris à part.

Le soin est sans aiguille. Buvez bien avant et après. Enceinte, ou un problème de circulation ? Appelez avant de réserver.'
 WHERE slug = 'corps-copie' AND COALESCE(description, '') = 'La philosophie du traitement Endospheres® est celle d’une beauté qui part de l’intérieur de l’organisme, sans les effets artificiels de méthodes plus invasives.';

UPDATE service SET description = 'La teinture des cils les fonce de la racine à la pointe : l’effet d’un mascara, sans mascara. Idéal pour les cils clairs, le sport, la piscine ou les vacances.

Combien de temps ça tient ? Environ quatre semaines.

Venez sans maquillage ni lentilles. Déjà réagi à une teinture ? Appelez avant de réserver.'
 WHERE slug = 'sourcils-cils-teinture-cils' AND COALESCE(description, '') = '';

UPDATE service SET description = 'La teinture des sourcils redonne de la présence à des sourcils clairs, blancs ou clairsemés. Arzu choisit la nuance avec vous, du plus discret au plus marqué.

Combien de temps ça tient ? Trois à quatre semaines.

Envie de revoir aussi la forme ? Choisissez la teinture avec épilation au fil. Déjà réagi à une teinture ? Appelez avant de réserver.'
 WHERE slug = 'sourcils-cils-teinture-sourcils' AND COALESCE(description, '') = '';

UPDATE service SET description = 'La teinture des cils et des sourcils en une séance, pour un regard dessiné dès le réveil. Les deux nuances sont accordées à vos cheveux et à votre teint.

Combien de temps ça tient ? Environ quatre semaines. Vous pouvez ajouter l’épilation au même rendez-vous.

Venez sans maquillage ni lentilles. Déjà réagi à une teinture ? Appelez avant de réserver.'
 WHERE slug = 'sourcils-cils-teinture-cils-sourcils' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Vos sourcils épilés au fil, puis teints : la forme et la couleur en une demi-heure. C’est la bonne formule pour des sourcils nets sans maquillage.

Avant de venir : laissez-les pousser deux semaines, Arzu pourra mieux choisir la forme. La couleur tient trois à quatre semaines.

Déjà réagi à une teinture ? Appelez avant de réserver.'
 WHERE slug = 'sourcils-cils-teinture-epilation-fil' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Le microblading redessine vos sourcils poil par poil, à la main, avec des traits très fins. Il comble les trous et rend une forme à des sourcils clairsemés ou trop épilés.

Comment ça se passe ? Arzu dessine d’abord la forme sur votre visage ; rien ne commence sans votre accord. La couleur est vive les premiers jours, puis s’adoucit. La retouche est comprise.

Combien de temps ça tient ? En général un à deux ans, selon la peau. Enceinte, sous traitement ou diabétique ? Appelez Arzu avant de réserver.'
 WHERE slug = 'sourcils-cils-microblading' AND COALESCE(description, '') = 'Transformez vos sourcils avec notre service de microblading, retouche comprise.';

UPDATE service SET description = 'Le microshading donne aux sourcils un effet poudré, comme un maquillage léger qui ne part pas le soir. Le pigment est déposé en petits points.

Microshading ou microblading ? Le microblading imite des poils ; le microshading remplit et convient mieux aux peaux grasses. Arzu vous aide à choisir. La retouche est comprise.

La couleur est vive les premiers jours, puis s’adoucit. Enceinte, sous traitement ou diabétique ? Appelez Arzu avant de réserver.'
 WHERE slug = 'sourcils-cils-microshading' AND COALESCE(description, '') = '';

UPDATE service SET description = 'La retouche ravive un microblading ou un microshading qui a pâli : Arzu reprend la forme, comble les manques et réajuste la couleur.

Quand la faire ? En général après un an, quand la couleur s’estompe.

La première retouche, quelques semaines après la pose, est déjà comprise : ne réservez pas ce soin, appelez. Sourcils faits ailleurs ? Appelez aussi, Arzu voudra les voir.'
 WHERE slug = 'retouche-sourcils' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Le rehaussement recourbe vos propres cils dès la racine : ils paraissent plus longs et le regard s’ouvre, sans extensions ni recourbe-cils.

Combien de temps ça tient ? Six à huit semaines, le temps que les cils se renouvellent.

Venez sans mascara ni lentilles, puis gardez vos cils au sec pendant 24 heures. Des yeux sensibles ? Appelez avant de réserver.'
 WHERE slug = 'rehaussement-de-cils' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation des sourcils au fil dessine une ligne très nette : le fil de coton attrape même les poils courts, sans cire ni produit.

Avant de venir : ne les épilez pas pendant deux semaines, Arzu aura plus de choix pour la forme.

À refaire toutes les trois à quatre semaines. La peau peut rougir une heure ou deux.'
 WHERE slug = 'epilation-fil-sourcils' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation de la lèvre au fil retire le duvet sans cire et sans brûler : elle convient aux peaux sensibles, ou à celles que la cire irrite.

Combien de temps ça tient ? Trois à quatre semaines. La peau peut rougir une heure ou deux ; évitez le maquillage juste après.'
 WHERE slug = 'epilation-fil-levre' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation du visage complet au fil : sourcils, lèvre, menton, joues et front en une séance. Le duvet disparaît, la peau est plus lisse et le maquillage tient mieux.

Le fil de coton travaille sans cire ni produit, ce qui convient aux peaux sensibles.

Venez sans maquillage. La peau peut rougir une heure ou deux. À refaire après trois à quatre semaines.'
 WHERE slug = 'epilation-fil-visage-complet' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation électrique traite les poils un par un, avec un courant très fin. Elle convient aussi aux poils blonds, roux ou blancs, que le laser ne voit pas.

Pour quelles zones ? Surtout les petites : menton, lèvre, ou quelques poils qui restent après le laser.

Le prix se compte à la minute, car la durée dépend du nombre de poils. Appelez Arzu : elle vous dira combien de temps prévoir.'
 WHERE slug = 'epilation-dielectrique-tarif' AND COALESCE(description, '') = 'Cette prestation sera ouverte à la réservation dès que sa durée de séance aura été confirmée.';

UPDATE service SET description = 'L’épilation laser du visage réduit durablement les poils du menton, de la lèvre et des joues. Une solution quand il faut sortir la pince chaque semaine.

Combien de séances ? Souvent six à huit : le laser n’agit que sur les poils en train de pousser. Sur le visage, les hormones jouent aussi, et une séance d’entretien peut être utile.

Avant la séance : rasez la zone la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.'
 WHERE slug = 'epilation-laser-visage' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation laser des aisselles, c’est la fin du rasage quotidien, des boutons et des poils incarnés. C’est souvent la zone qui réagit le mieux.

Combien de séances ? Souvent six à huit, espacées de quelques semaines. La repousse est plus lente et plus fine dès les premières.

Avant la séance : rasez la zone la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.

Le jour même, venez sans déodorant.'
 WHERE slug = 'epilation-laser-aisselles' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation laser du maillot, brésilienne ou intégrale au même prix. Elle réduit durablement les poils et évite les boutons du rasoir et les poils incarnés.

Est-ce douloureux ? On sent des picotements brefs et chauds, plus marqués à cet endroit. Arzu s’adapte et fait des pauses.

Combien de séances ? Souvent six à huit, espacées de quelques semaines.

Avant la séance : rasez la zone la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.'
 WHERE slug = 'epilation-laser-bikini' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation laser des demi-jambes traite du genou à la cheville en une heure. Fini le rasage à refaire tous les deux jours en été.

Combien de séances ? Souvent six à huit, espacées de six à huit semaines. En commençant à l’automne, l’essentiel sera fait avant la belle saison.

Avant la séance : rasez vos jambes la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.'
 WHERE slug = 'epilation-laser-demi-jambes' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation laser des jambes complètes, des chevilles aux cuisses, en un seul rendez-vous de deux heures.

Combien de séances ? Souvent six à huit, espacées de six à huit semaines. Commencez à l’automne : il faut éviter le soleil avant et après chaque séance.

Avant la séance : rasez vos jambes la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.'
 WHERE slug = 'epilation-laser-jambes-completes' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation laser des bras entiers, pour des poils foncés qui se voient ou qui gênent. Le résultat reste naturel : la pilosité diminue de séance en séance.

Est-ce que ça marche sur un duvet clair ? Non, le laser vise la couleur du poil. S’il est blond, roux ou blanc, demandez conseil avant de réserver.

Combien de séances ? Souvent six à huit. Avant la séance : rasez la zone la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.'
 WHERE slug = 'epilation-laser-bras' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation laser du dos, demandée surtout par les hommes : une zone qu’on ne peut pas raser ni épiler seul. Une heure suffit pour tout le dos.

Combien de séances ? Souvent six à huit, espacées de quelques semaines. Vous pouvez viser un dos net ou une pilosité simplement moins dense.

Avant la séance : faites-vous raser le dos la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.'
 WHERE slug = 'epilation-laser-dos' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation laser du torse et du ventre, pour les hommes qui en ont assez de la tondeuse et des poils qui piquent. Vous choisissez : peau nette ou pilosité allégée.

Combien de séances ? Souvent six à huit. La peau du torse est sensible, Arzu règle l’appareil en conséquence.

Avant la séance : rasez le torse la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.'
 WHERE slug = 'epilation-laser-torse' AND COALESCE(description, '') = '';

UPDATE service SET description = 'L’épilation laser du corps entier réunit toutes les zones dans un rendez-vous de deux heures : jambes, bras, aisselles, maillot. Moins de déplacements, et un prix plus bas que zone par zone.

Combien de séances ? Souvent six à huit, espacées de six à huit semaines. Arzu fait le point avec vous à chaque fois et laisse de côté ce qui n’en a plus besoin.

Avant la séance : rasez toutes les zones la veille, sans cire ni pince depuis quatre semaines, et sans bronzage récent. Enceinte, sous traitement ou peau bronzée ? Appelez Arzu avant de réserver.'
 WHERE slug = 'epilation-laser-corps-entier' AND COALESCE(description, '') = '';

UPDATE service SET description = 'Un soin du dos purifiant à l’argile, contre les boutons, les points noirs et l’excès de sébum. C’est l’équivalent d’un soin du visage, là où vos mains n’arrivent pas.

Comment ça se passe ? Nettoyage, gommage, puis masque à l’argile : une heure au calme.

Pour qui ? Femmes et hommes, avant l’été, une robe dos nu, ou quand le sport et la transpiration marquent la peau.'
 WHERE slug = 'soin-purifiant-du-dos-a-l-argile' AND COALESCE(description, '') = 'Un soin complet du dos à l’argile qui nettoie la peau en profondeur et aide à éliminer les boutons et les impuretés.';

-- Les pages sont prérendues : `cron.php publish` relance la mise en ligne.
INSERT INTO site_publication (id, requestedAt) VALUES ('default', UTC_TIMESTAMP(3)) ON DUPLICATE KEY UPDATE requestedAt = VALUES(requestedAt);
