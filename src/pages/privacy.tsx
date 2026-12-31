import { LegalLayout } from '@/components/legal/legal-layout'
import { LEGAL_LAST_UPDATED } from '@/lib/config/legal'
import { createPageMetadata } from '@/lib/config/seo'
import { contact } from '@/lib/constants/contact'

export const meta = () =>
  createPageMetadata({
    title: 'Politique de confidentialité',
    description:
      'Comment Arbeauté collecte, utilise et protège les données transmises lors d’une réservation en ligne.',
    path: '/politique-de-confidentialite',
  })

const PrivacyPage = () => (
  <LegalLayout
    title="Politique de confidentialité"
    lastUpdated={LEGAL_LAST_UPDATED}
  >
    <section>
      <h2>Responsable du traitement</h2>
      <p>
        {contact.owner}, {contact.name}, {contact.address}, est responsable du
        traitement des données collectées sur ce site. Pour toute question
        relative à vos données, écrivez à{' '}
        <a href={`mailto:${contact.email}`}>{contact.email}</a> ou appelez le{' '}
        <a href={`tel:${contact.phoneRaw}`}>{contact.phone}</a>.
      </p>
      <p>
        Ce site n’a aucune activité publicitaire, ne revend aucune donnée, ne
        constitue aucun profil et ne prend aucune décision automatisée à votre
        sujet.
      </p>
    </section>

    <section>
      <h2>Ce que vous nous donnez en réservant</h2>
      <p>
        Une réservation en ligne demande votre <strong>prénom</strong>, votre{' '}
        <strong>nom</strong>, votre <strong>adresse e-mail</strong>, votre{' '}
        <strong>numéro de téléphone</strong> et, si vous le souhaitez, un{' '}
        <strong>commentaire</strong> libre. Ces informations servent à créer le
        rendez-vous, à vous l’envoyer par e-mail, à vous le rappeler et à vous
        permettre de le retrouver dans l’espace « Mes rendez-vous ». Le
        lendemain de votre visite, un seul e-mail vous propose de donner votre
        avis ; il ne part pas si vous avez arrêté les rappels. N’écrivez dans le
        commentaire une information sur votre santé que si elle est utile au
        soin.
      </p>
      <p>
        Une demande de dernière minute — une heure trop proche pour être
        réservée en ligne — enregistre les mêmes informations, plus le motif
        éventuel du refus.
      </p>
      <p>
        Lorsqu’un forfait est choisi, le site conserve aussi son nom, son prix,
        le nombre de séances, les soins autorisés, sa date de validité et le
        choix d’un paiement sur place en une, deux ou trois fois. Il ne conserve
        ni carte, ni compte bancaire, ni échéancier de paiement.
      </p>
      <p>
        <strong>Chaque rendez-vous conserve une copie</strong> du nom, de
        l’adresse e-mail et du numéro tels qu’ils étaient au moment de la
        réservation, ainsi que le nom, le prix et la durée de la prestation
        d’alors. C’est ce qui permet de relire un rendez-vous ancien tel qu’il a
        eu lieu, même si vos coordonnées ou le catalogue ont changé depuis.
      </p>
    </section>

    <section>
      <h2>Ce que l’institut peut ajouter</h2>
      <p>
        {contact.owner} peut inscrire sur votre fiche une{' '}
        <strong>note interne</strong>, vos <strong>préférences</strong> (un
        horaire qui vous convient mieux, par exemple) et, si vous le souhaitez,
        vos <strong>allergies</strong>. Les allergies sont une donnée de santé :
        elles ne servent qu’à vous soigner sans risque, et vous pouvez les faire
        effacer quand vous voulez. Ces champs ne sont visibles que dans
        l’administration : ils n’apparaissent jamais dans l’espace « Mes
        rendez-vous » ni dans aucun e-mail. Vous pouvez en demander la
        communication ou la suppression.
      </p>
      <p>
        Le site conserve par ailleurs un{' '}
        <strong>journal des modifications</strong> — qui a créé, déplacé ou
        annulé quel rendez-vous, et quand — ainsi qu’un{' '}
        <strong>journal des e-mails envoyés</strong>, qui retient l’adresse
        destinataire, l’objet et le résultat de l’envoi. Le premier sert à
        retrouver ce qui s’est passé en cas de désaccord ; le second à savoir si
        un message est bien parti.
      </p>
    </section>

    <section>
      <h2>L’espace « Mes rendez-vous »</h2>
      <p>
        Il s’ouvre avec un <strong>code reçu par e-mail</strong>, ou avec le
        bouton « Déplacer ou annuler » de nos messages. Dans les deux cas, il
        faut lire votre boîte : connaître votre adresse ne suffit pas. Ne
        transférez pas ces messages, leur bouton ouvre votre espace pendant 30
        jours.
      </p>
      <p>
        Le code sert une seule fois, pendant 15 minutes. Le site n’en garde
        qu’une empreinte, effacée dès qu’il a servi. L’appareil reste ensuite
        reconnu 30 jours, sauf si vous choisissez « Se déconnecter » : faites-le
        sur un appareil partagé.
      </p>
      <p>
        Une réservation peut être faite avec votre adresse sans ouvrir votre
        espace ni changer votre fiche. Vous en recevez alors la confirmation. Le
        site ne conserve aucun moyen de paiement ni aucune donnée bancaire.
      </p>
      <p>
        L’espace affiche vos rendez-vous à venir, vos demandes en attente de
        réponse, et un historique limité à vos huit derniers rendez-vous, quel
        qu’en soit le statut.
      </p>
      <p>
        Sous « Mes coordonnées », vous pouvez changer votre téléphone et votre
        adresse e-mail, arrêter les rappels et{' '}
        <strong>télécharger vos données</strong>. Une nouvelle adresse est
        confirmée par un code, et l’ancienne est prévenue du changement.
      </p>
      <p>
        Pour limiter les essais, le nombre de tentatives d’identification est
        plafonné par adresse IP. Ce décompte est conservé sous forme d’empreinte
        chiffrée :{' '}
        <strong>votre adresse IP n’est jamais enregistrée en clair</strong>.
      </p>
    </section>

    <section>
      <h2>Cookies</h2>
      <p>
        Ce site dépose deux cookies strictement nécessaires à son
        fonctionnement, et ceux de PostHog seulement si vous acceptez
        l’enregistrement de votre visite. Aucun cookie publicitaire.
      </p>
      <ul>
        <li>
          <strong>arbeaute_customer_session</strong> — ouvre l’espace « Mes
          rendez-vous ». Durée : <strong>30 jours</strong>.
        </li>
        <li>
          <strong>arbeaute_admin_session</strong> — réservé à {contact.owner}{' '}
          pour l’administration. Durée : <strong>30 jours</strong>.
        </li>
        <li>
          <strong>ph_…_posthog</strong> et <strong>ph_…_posthog_cpm</strong> —
          relient entre elles les pages d’une visite enregistrée, et vos visites
          suivantes. Posés <strong>seulement après votre accord</strong>, avec
          une copie dans la mémoire du navigateur, et retirés si vous changez
          d’avis. Durée : <strong>un an</strong> au plus.
        </li>
      </ul>
      <p>
        Les deux premiers sont posés en <code>httpOnly</code> (inaccessibles au
        JavaScript de la page), <code>secure</code> (transmis uniquement en
        HTTPS) et <code>sameSite=lax</code>. Ils ne contiennent{' '}
        <strong>aucune coordonnée</strong> : seulement un identifiant technique
        opaque, accompagné d’une signature qui empêche de les fabriquer ou de
        les modifier. Ils sont <strong>signés, non chiffrés</strong> — la
        distinction compte, et nous préférons l’écrire.
      </p>
      <p>
        Votre navigateur peut par ailleurs mémoriser localement que vous avez
        écarté une annonce ou la proposition d’installer le site en application,
        et votre réponse sur l’enregistrement des visites. Ces informations ne
        quittent jamais votre appareil. Jusqu’à la fermeture de l’onglet, il
        garde aussi le soin, la date et l’heure d’une réservation en cours,
        jamais vos coordonnées.
      </p>
    </section>

    <section>
      <h2>Mesure d’audience</h2>
      <p>
        Le site compte ses visites lui-même, <strong>sans cookie</strong>. Il
        garde des totaux par jour : combien de fois chaque page a été vue,
        depuis quel type de site les visites arrivent (une recherche Google,
        Instagram, un annuaire) et combien ont mené à une réservation. Il ne
        garde <strong>ni votre adresse IP, ni votre appareil</strong>. Pour
        éviter les abus, le nombre d’envois est plafonné par adresse IP, sous
        forme d’empreinte effacée ensuite.
      </p>
      <p>
        Un prestataire, <strong>PostHog</strong>, nous aide en plus à comprendre
        où le site est difficile à utiliser et à savoir quand il tombe en panne.
      </p>
      <ul>
        <li>
          <strong>Sans votre accord</strong>, il reçoit les pages vues, les
          clics, les étapes atteintes dans la réservation et les erreurs
          techniques. Rien n’est écrit sur votre appareil avant votre réponse ;
          si vous refusez, seuls y restent ce choix et un repère effacé avec
          l’onglet. Pour ne pas compter deux fois la même visite, PostHog
          calcule une empreinte à partir de la date, de votre adresse IP, de
          votre navigateur et de l’adresse du site. Elle change chaque jour, et
          l’adresse IP n’est pas conservée.
        </li>
        <li>
          <strong>Avec votre accord</strong>, votre visite est aussi enregistrée
          : nous revoyons les pages, les clics et le défilement.{' '}
          <strong>Ce que vous écrivez est masqué</strong>, de même que votre
          nom, votre adresse et votre numéro quand le site les affiche. Le soin
          et l’heure choisis restent visibles, sans nom à côté. « Mes
          rendez-vous » et la réservation d’une séance de forfait ne sont jamais
          enregistrés.
        </li>
      </ul>
      <p>
        Les enregistrements sont gardés <strong>un mois</strong>, le reste{' '}
        <strong>un an</strong>. Nous ne relions jamais ces mesures à votre fiche
        ni à vos rendez-vous. Pour changer d’avis, choisissez « Enregistrement
        des visites » en bas de chaque page du site : un refus arrête
        l’enregistrement aussitôt. Si votre navigateur demande à ne pas être
        suivi, rien n’est mesuré et rien ne vous est demandé.
      </p>
    </section>

    <section>
      <h2>Prestataires qui traitent vos données</h2>
      <p>
        Le site ne travaille avec aucun autre prestataire que ceux-ci, et aucune
        donnée n’est vendue ni transmise à des fins commerciales.
      </p>
      <ul>
        <li>
          <strong>Hostinger International Ltd</strong> — hébergement du site, de
          la base de données des rendez-vous, des fiches et du catalogue, des
          images des prestations et des formulaires de consentement en PDF, sur
          des serveurs situés dans l’Union européenne.
        </li>
        <li>
          <strong>Hostinger</strong>, également, pour l’envoi des e-mails depuis
          la messagerie de l’institut ; ses serveurs d’envoi s’appuient sur le
          relais MailChannels. Le message transmis contient votre prénom, votre
          nom, votre adresse, la prestation, la date et le prix, ainsi qu’un
          fichier d’agenda en pièce jointe.
        </li>
        <li>
          <strong>PostHog Inc.</strong> — la mesure décrite ci-dessus, sur des
          serveurs situés en Allemagne. Il ne reçoit ni votre nom, ni vos
          coordonnées, ni vos commentaires.
        </li>
        <li>
          <strong>Google</strong> — uniquement la carte affichée sur la page de
          contact, chargée depuis Google Maps. Ce cadre est fourni par Google,
          qui peut y déposer ses propres identifiants ; il ne se charge que sur
          les écrans larges, et la page reste entièrement utilisable sans lui.
        </li>
      </ul>
      <p>
        Ces prestataires sont établis hors de Suisse : Hostinger dans l’Union
        européenne, MailChannels, PostHog et Google aux États-Unis. Les données
        transmises se limitent à ce que chacun a besoin de traiter pour le
        service qu’il rend.
      </p>
      <p>
        Les polices de caractères sont téléchargées une fois à la construction
        du site et servies depuis notre propre domaine :{' '}
        <strong>votre navigateur n’interroge jamais Google Fonts</strong>.
      </p>
    </section>

    <section>
      <h2>Combien de temps vos données sont conservées</h2>
      <p>
        <strong>
          Vos rendez-vous et votre fiche ne s’effacent pas d’eux-mêmes.
        </strong>{' '}
        Les rendez-vous, y compris annulés, restent dans l’historique de
        l’institut, qui en a besoin pour son suivi et sa comptabilité.
      </p>
      <p>
        Vous pouvez demander à tout moment l’
        <strong>effacement de vos coordonnées</strong>. Il remplace votre nom,
        votre adresse et votre numéro par une mention neutre, sur votre fiche
        comme sur tous vos rendez-vous, passés compris, et ferme immédiatement
        toute session ouverte. Le rendez-vous lui-même — sa date, sa prestation,
        son prix — subsiste sans plus vous désigner.
      </p>
      <p>
        Cet effacement couvre aussi le{' '}
        <strong>journal des e-mails envoyés</strong> : l’adresse destinataire y
        est remplacée. Le <strong>journal des modifications</strong> garde la
        date et la nature des changements ; vous pouvez demander à en faire
        retirer ce qui vous concerne en écrivant à{' '}
        <a href={`mailto:${contact.email}`}>{contact.email}</a>.
      </p>
    </section>

    <section>
      <h2>Vos droits</h2>
      <p>
        Conformément à la loi fédérale sur la protection des données, vous
        pouvez demander l’accès à vos données, leur rectification, leur
        effacement, leur remise dans un format lisible, ainsi que vous opposer à
        leur traitement. « Mes rendez-vous » permet déjà d’en corriger et d’en
        télécharger une partie. Pour le reste, écrivez à{' '}
        <a href={`mailto:${contact.email}`}>{contact.email}</a> ou appelez le{' '}
        <a href={`tel:${contact.phoneRaw}`}>{contact.phone}</a> ; il vous sera
        répondu dans les meilleurs délais.
      </p>
      <p>
        Si la réponse ne vous satisfait pas, vous pouvez saisir le Préposé
        fédéral à la protection des données et à la transparence (PFPDT), à
        Berne.
      </p>
    </section>
  </LegalLayout>
)

export default PrivacyPage
