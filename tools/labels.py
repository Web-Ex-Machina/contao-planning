# Source of all back-office and front labels: {xlf file: {trans-unit id: (en, fr)}}.

def fields(table, items):
    out = {}
    for name, en, en_d, fr, fr_d in items:
        out[f'{table}.{name}.0'] = (en, fr)
        out[f'{table}.{name}.1'] = (en_d, fr_d)
    return out

def plain(table, items):
    return {f'{table}.{k}': v for k, v in items.items()}

P = 'tl_wem_planning'
LABELS = {
    'modules': plain('MOD', {
        'wem_planning': ('Planning', 'Planning'),
        'wem_planning_plannings.0': ('Plannings', 'Plannings'),
        'wem_planning_plannings.1': ('Booking agendas, types and bookings.', 'Agendas de réservation, types et réservations.'),
        'wem_planning_resources.0': ('Resources', 'Ressources'),
        'wem_planning_resources.1': ('People or rooms that receive bookings, with their hours.', 'Personnes ou salles qui reçoivent des réservations, avec leurs horaires.'),
        'wem_planning_closures.0': ('Closures', 'Fermetures'),
        'wem_planning_closures.1': ('Closed periods for a planning or a resource.', 'Périodes de fermeture d\'un planning ou d\'une ressource.'),
    }),
    P: {
        **fields(P, [
            ('title', 'Title', 'Name of the planning.', 'Titre', 'Nom du planning.'),
            ('alias', 'Alias', 'Unique reference.', 'Alias', 'Référence unique.'),
            ('slotStep', 'Slot step', 'Minutes between two possible start times.', 'Pas des créneaux', 'Minutes entre deux débuts possibles.'),
            ('minNotice', 'Minimum notice', 'Hours between now and the first bookable slot.', 'Délai minimum', 'Heures entre maintenant et le premier créneau réservable.'),
            ('maxAhead', 'Booking horizon', 'How many days ahead visitors can book.', 'Horizon de réservation', 'Nombre de jours à l\'avance où l\'on peut réserver.'),
            ('changeUntil', 'Change deadline', 'Hours before start until which visitors may move or cancel (0 = never).', 'Délai de modification', 'Heures avant le début jusqu\'auxquelles on peut déplacer ou annuler (0 = jamais).'),
            ('expireAfter', 'Pending expiry', 'Hours a booking may stay pending before it expires (0 = never).', 'Expiration des demandes', 'Heures pendant lesquelles une demande peut rester en attente (0 = jamais).'),
            ('reminderBefore', 'Reminder', 'Hours before start to send the reminder (0 = off).', 'Rappel', 'Heures avant le début pour envoyer le rappel (0 = aucun).'),
            ('manageJumpTo', 'Manage page', 'Page holding the "Planning manage" element.', 'Page de gestion', 'Page contenant l\'élément « Gestion de réservation ».'),
            ('staffEmail', 'Staff email', 'Comma-separated addresses that get staff notifications.', 'E-mail équipe', 'Adresses (séparées par des virgules) qui reçoivent les notifications équipe.'),
            ('nc_booked', 'Notification: booked', 'Sent when a booking is made.', 'Notification : réservation', 'Envoyée à la réservation.'),
            ('nc_confirmed', 'Notification: confirmed', 'Sent when a booking is confirmed.', 'Notification : confirmation', 'Envoyée à la confirmation.'),
            ('nc_refused', 'Notification: refused', 'Sent when staff refuse a booking.', 'Notification : refus', 'Envoyée quand l\'équipe refuse.'),
            ('nc_moved', 'Notification: moved', 'Sent when a booking is moved.', 'Notification : déplacement', 'Envoyée au déplacement.'),
            ('nc_cancelled', 'Notification: cancelled', 'Sent when a booking is cancelled.', 'Notification : annulation', 'Envoyée à l\'annulation.'),
            ('nc_expired', 'Notification: expired', 'Sent when a pending booking expires.', 'Notification : expiration', 'Envoyée quand une demande expire.'),
            ('nc_reminder', 'Notification: reminder', 'Sent before the booking.', 'Notification : rappel', 'Envoyée avant le rendez-vous.'),
            ('published', 'Published', 'Visitors can book in this planning.', 'Publié', 'Les visiteurs peuvent réserver dans ce planning.'),
        ]),
        **plain(P, {
            'title_legend': ('Title', 'Titre'), 'rules_legend': ('Slot rules', 'Règles des créneaux'),
            'manage_legend': ('Manage link', 'Lien de gestion'), 'notification_legend': ('Notifications', 'Notifications'),
            'publish_legend': ('Publish', 'Publication'),
            'types.0': ('Booking types', 'Types de rendez-vous'), 'types.1': ('Edit booking types of planning ID %s', 'Modifier les types du planning ID %s'),
            'bookings.0': ('Bookings', 'Réservations'), 'bookings.1': ('Show bookings of planning ID %s', 'Voir les réservations du planning ID %s'),
        }),
    },
    f'{P}_resource': {
        **fields(f'{P}_resource', [
            ('name', 'Name', 'Name shown to visitors.', 'Nom', 'Nom affiché aux visiteurs.'),
            ('email', 'Email', 'Gets staff notifications for own bookings.', 'E-mail', 'Reçoit les notifications de ses propres réservations.'),
            ('description', 'Description', 'Shown to visitors when choosing.', 'Description', 'Affichée aux visiteurs lors du choix.'),
            ('image', 'Image', 'Photo shown to visitors.', 'Image', 'Photo affichée aux visiteurs.'),
            ('plannings', 'Plannings', 'Plannings this resource works in. A shared resource is never booked twice at once.', 'Plannings', 'Plannings où travaille cette ressource. Une ressource partagée n\'est jamais réservée deux fois en même temps.'),
            ('user', 'Back-office user', 'User linked to this resource (for "own bookings" rights).', 'Utilisateur back-office', 'Utilisateur lié à cette ressource (pour le droit « ses réservations »).'),
            ('published', 'Published', 'Resource can receive bookings.', 'Publié', 'La ressource peut recevoir des réservations.'),
        ]),
        **plain(f'{P}_resource', {
            'title_legend': ('Resource', 'Ressource'), 'planning_legend': ('Plannings', 'Plannings'),
            'details_legend': ('Details', 'Détails'), 'publish_legend': ('Publish', 'Publication'),
            'hours.0': ('Opening hours', 'Horaires'), 'hours.1': ('Edit hours of resource ID %s', 'Modifier les horaires de la ressource ID %s'),
        }),
    },
    f'{P}_hours': {
        **fields(f'{P}_hours', [
            ('planning', 'Planning', 'Planning these hours apply to (empty = all plannings of the resource).', 'Planning', 'Planning concerné (vide = tous les plannings de la ressource).'),
            ('weekday', 'Weekday', 'Day of the week.', 'Jour', 'Jour de la semaine.'),
            ('startTime', 'Opens at', 'Format HH:MM.', 'Ouverture', 'Format HH:MM.'),
            ('endTime', 'Closes at', 'Format HH:MM.', 'Fermeture', 'Format HH:MM.'),
        ]),
        **plain(f'{P}_hours', {
            'hours_legend': ('Hours', 'Horaires'), 'allPlannings': ('All plannings', 'Tous les plannings'),
            'invalidTime': ('Please enter a time as HH:MM.', 'Veuillez saisir une heure au format HH:MM.'),
            'endBeforeStart': ('Closing time must be after opening time.', 'L\'heure de fermeture doit suivre l\'heure d\'ouverture.'),
            **{f'weekdays.{i}': v for i, v in enumerate([('Monday', 'Lundi'), ('Tuesday', 'Mardi'), ('Wednesday', 'Mercredi'), ('Thursday', 'Jeudi'), ('Friday', 'Vendredi'), ('Saturday', 'Samedi'), ('Sunday', 'Dimanche')], 1)},
        }),
    },
    f'{P}_closure': {
        **fields(f'{P}_closure', [
            ('planning', 'Planning', 'Empty = every planning (resource holiday).', 'Planning', 'Vide = tous les plannings (congé d\'une ressource).'),
            ('resource', 'Resource', 'Empty = every resource of the planning.', 'Ressource', 'Vide = toutes les ressources du planning.'),
            ('start', 'From', 'Start of the closure.', 'Du', 'Début de la fermeture.'),
            ('end', 'To', 'End of the closure.', 'Au', 'Fin de la fermeture.'),
            ('label', 'Label', 'Reason, e.g. "Holidays".', 'Libellé', 'Motif, par ex. « Congés ».'),
        ]),
        **plain(f'{P}_closure', {'closure_legend': ('Closure', 'Fermeture'), 'period_legend': ('Period', 'Période')}),
    },
    f'{P}_type': {
        **fields(f'{P}_type', [
            ('title', 'Title', 'E.g. "Haircut".', 'Titre', 'Par ex. « Coupe ».'),
            ('alias', 'Alias', 'Unique reference.', 'Alias', 'Référence unique.'),
            ('description', 'Description', 'Shown to visitors.', 'Description', 'Affichée aux visiteurs.'),
            ('duration', 'Duration', 'Minutes.', 'Durée', 'Minutes.'),
            ('bufferBefore', 'Buffer before', 'Free minutes needed before.', 'Battement avant', 'Minutes libres nécessaires avant.'),
            ('bufferAfter', 'Buffer after', 'Free minutes needed after.', 'Battement après', 'Minutes libres nécessaires après.'),
            ('resources', 'Resources', 'Who can do this booking type.', 'Ressources', 'Qui peut assurer ce type de rendez-vous.'),
            ('autoConfirm', 'Confirm automatically', 'Otherwise staff confirm each booking.', 'Confirmer automatiquement', 'Sinon l\'équipe confirme chaque réservation.'),
            ('published', 'Published', 'Visitors can choose this type.', 'Publié', 'Les visiteurs peuvent choisir ce type.'),
        ]),
        **plain(f'{P}_type', {
            'title_legend': ('Title', 'Titre'), 'time_legend': ('Duration', 'Durée'),
            'resource_legend': ('Resources and confirmation', 'Ressources et confirmation'), 'publish_legend': ('Publish', 'Publication'),
        }),
    },
    f'{P}_booking': {
        **fields(f'{P}_booking', [
            ('type', 'Booking type', '', 'Type de rendez-vous', ''),
            ('resource', 'Resource', '', 'Ressource', ''),
            ('start', 'Start', '', 'Début', ''),
            ('end', 'End', '', 'Fin', ''),
            ('status', 'Status', '', 'Statut', ''),
            ('firstname', 'First name', '', 'Prénom', ''),
            ('lastname', 'Last name', '', 'Nom', ''),
            ('email', 'Email', '', 'E-mail', ''),
            ('phone', 'Phone', '', 'Téléphone', ''),
            ('message', 'Message', '', 'Message', ''),
            ('tokenHash', 'Link hash', '', 'Empreinte du lien', ''),
            ('tokenNonce', 'Link code', '', 'Code du lien', ''),
            ('createdAt', 'Created', '', 'Créée le', ''),
            ('reminderSentAt', 'Reminder sent', '', 'Rappel envoyé', ''),
            ('history', 'History', '', 'Historique', ''),
        ]),
        **plain(f'{P}_booking', {
            'booking_legend': ('Booking', 'Réservation'), 'contact_legend': ('Contact', 'Contact'),
            'statuses.awaiting_payment': ('Awaiting payment', 'Paiement en attente'),
            'statuses.pending': ('Pending', 'En attente'), 'statuses.confirmed': ('Confirmed', 'Confirmée'),
            'statuses.refused': ('Refused', 'Refusée'), 'statuses.cancelled': ('Cancelled', 'Annulée'),
            'statuses.expired': ('Expired', 'Expirée'),
        }),
    },
}

LABELS['nc_tokens'] = plain('nc_tokens.wem_planning', {
    'booking_id': ('Booking ID', 'ID de la réservation'),
    'booking_date': ('Booking date', 'Date du rendez-vous'),
    'booking_start': ('Start time', 'Heure de début'),
    'booking_end': ('End time', 'Heure de fin'),
    'booking_status': ('Status', 'Statut'),
    'booking_firstname': ('Client first name', 'Prénom du client'),
    'booking_lastname': ('Client last name', 'Nom du client'),
    'booking_email': ('Client email', 'E-mail du client'),
    'booking_phone': ('Client phone', 'Téléphone du client'),
    'booking_message': ('Client message', 'Message du client'),
    'type_title': ('Booking type', 'Type de rendez-vous'),
    'resource_name': ('Resource name', 'Nom de la ressource'),
    'resource_email': ('Resource email', 'E-mail de la ressource'),
    'planning_title': ('Planning title', 'Titre du planning'),
    'staff_email': ('Staff email', 'E-mail de l\'équipe'),
    'manage_url': ('Personal link to move or cancel', 'Lien personnel pour déplacer ou annuler'),
})
LABELS['tl_nc_notification'] = {
    'tl_nc_notification.type.wem_planning.0': ('Planning booking', 'Réservation planning'),
    'tl_nc_notification.type.wem_planning.1': ('Sent on booking events (booked, confirmed, refused, moved, cancelled, expired, reminder).', 'Envoyée lors des événements de réservation (réservation, confirmation, refus, déplacement, annulation, expiration, rappel).'),
}

LABELS['default'] = {
    **plain('CTE', {
        'wem_planning': ('Planning', 'Planning'),
        'planning_booking.0': ('Planning booking', 'Réservation planning'),
        'planning_booking.1': ('Lets visitors book a slot.', 'Permet aux visiteurs de réserver un créneau.'),
        'planning_manage.0': ('Planning manage', 'Gestion de réservation'),
        'planning_manage.1': ('Lets visitors move or cancel their booking from the personal link.', 'Permet aux visiteurs de déplacer ou annuler leur réservation depuis le lien personnel.'),
    }),
    **plain('MSC.wem_planning', {
        'unavailable': ('Online booking is not available right now.', 'La réservation en ligne n\'est pas disponible pour le moment.'),
        'chooseType': ('What would you like to book?', 'Que souhaitez-vous réserver ?'),
        'chooseResource': ('With whom?', 'Avec qui ?'),
        'anyResource': ('No preference', 'Pas de préférence'),
        'noResource': ('Nobody can take this booking right now.', 'Personne ne peut assurer ce rendez-vous pour le moment.'),
        'chooseDay': ('Choose a day', 'Choisissez un jour'),
        'chooseSlot': ('Choose a time', 'Choisissez un horaire'),
        'noSlot': ('No time left on this day.', 'Plus aucun horaire ce jour-là.'),
        'prevWeek': ('Previous week', 'Semaine précédente'),
        'nextWeek': ('Next week', 'Semaine suivante'),
        'slots': ('{0} no slot|{1} 1 slot|]1,Inf[ %count% slots', '{0} aucun créneau|{1} 1 créneau|]1,Inf[ %count% créneaux'),
        'minutes': ('%count% min', '%count% min'),
        'yourDetails': ('Your details', 'Vos coordonnées'),
        'book': ('Book', 'Réserver'),
        'back': ('Back', 'Retour'),
        'change': ('Change', 'Modifier'),
        'emailComing': ('You will get an email with a personal link to move or cancel.', 'Vous allez recevoir un e-mail avec un lien personnel pour déplacer ou annuler.'),
        'done.pending': ('Request sent: we will confirm soon.', 'Demande envoyée : nous la confirmons rapidement.'),
        'done.confirmed': ('Booking confirmed.', 'Rendez-vous confirmé.'),
        'field.firstname': ('First name', 'Prénom'),
        'field.lastname': ('Last name', 'Nom'),
        'field.email': ('Email', 'E-mail'),
        'field.phone': ('Phone', 'Téléphone'),
        'field.message': ('Message', 'Message'),
        'field.consent': ('I agree that my details are used to handle this booking.', 'J\'accepte que mes coordonnées soient utilisées pour gérer ce rendez-vous.'),
        'error.required': ('This field is required.', 'Ce champ est obligatoire.'),
        'error.email': ('Please enter a valid email address.', 'Veuillez saisir une adresse e-mail valide.'),
        'error.phone': ('Please enter a valid phone number.', 'Veuillez saisir un numéro de téléphone valide.'),
        'error.too_long': ('This text is too long.', 'Ce texte est trop long.'),
        'error.consent': ('Please accept to continue.', 'Veuillez accepter pour continuer.'),
        'error.slot_taken': ('This time was just taken. Please choose another one.', 'Cet horaire vient d\'être pris. Veuillez en choisir un autre.'),
        **{f'weekday.{i}': v for i, v in enumerate([('Mon', 'Lun'), ('Tue', 'Mar'), ('Wed', 'Mer'), ('Thu', 'Jeu'), ('Fri', 'Ven'), ('Sat', 'Sam'), ('Sun', 'Dim')], 1)},
    }),
}
LABELS['tl_content'] = {
    **fields('tl_content', [
        ('wem_planning', 'Planning', 'Planning to book in.', 'Planning', 'Planning dans lequel réserver.'),
        ('wem_planning_type', 'Fixed booking type', 'Optional: skip the type choice.', 'Type imposé', 'Facultatif : saute le choix du type.'),
    ]),
    'tl_content.wem_planning_legend': ('Planning', 'Planning'),
}

LABELS['default'].update(plain('MSC.wem_planning', {
    'linkInvalid': ('This link is not valid any more.', 'Ce lien n\'est plus valide.'),
    'move': ('Move', 'Déplacer'),
    'cancel': ('Cancel the booking', 'Annuler le rendez-vous'),
    'cancelQuestion': ('Do you really want to cancel this booking?', 'Voulez-vous vraiment annuler ce rendez-vous ?'),
    'cancelConfirm': ('Yes, cancel', 'Oui, annuler'),
    'moveQuestion': ('Move the booking to %date% at %time%?', 'Déplacer le rendez-vous au %date% à %time% ?'),
    'moveConfirm': ('Yes, move', 'Oui, déplacer'),
    'tooLateToChange': ('This booking can no longer be changed online. Please contact us.', 'Ce rendez-vous ne peut plus être modifié en ligne. Merci de nous contacter.'),
    'message.moved': ('Your booking has been moved.', 'Votre rendez-vous a été déplacé.'),
    'message.cancelled': ('Your booking has been cancelled.', 'Votre rendez-vous a été annulé.'),
    'error.too_late': ('It is too late to change this booking.', 'Il est trop tard pour modifier ce rendez-vous.'),
    'status.pending': ('Pending', 'En attente'),
    'status.confirmed': ('Confirmed', 'Confirmé'),
}))

LABELS['default'].update(plain('MSC.wem_planning', {
    'be.confirm': ('Booking confirmed.', 'Réservation confirmée.'),
    'be.refuse': ('Booking refused.', 'Réservation refusée.'),
    'be.cancel': ('Booking cancelled.', 'Réservation annulée.'),
    'be.notAllowed': ('This action is not possible for this booking any more.', 'Cette action n\'est plus possible pour cette réservation.'),
    'be.slotTaken': ('This time is not free (hours, closure or other booking). Tick "Force" to save anyway.', 'Cet horaire n\'est pas libre (horaires, fermeture ou autre réservation). Cochez « Forcer » pour enregistrer quand même.'),
    'rights.own': ('Own resources (linked to the user)', 'Ses propres ressources (liées à l\'utilisateur)'),
    'rights.view': ('View', 'Voir'), 'rights.confirm': ('Confirm', 'Confirmer'), 'rights.refuse': ('Refuse', 'Refuser'),
    'rights.cancel': ('Cancel', 'Annuler'), 'rights.edit': ('Edit', 'Modifier'), 'rights.delete': ('Delete', 'Supprimer'),
    'rights.create': ('Create', 'Créer'),
}))
LABELS[f'{P}_booking'].update({
    **fields(f'{P}_booking', [('forceSlot', 'Force', 'Save even if the time is not free.', 'Forcer', 'Enregistrer même si l\'horaire n\'est pas libre.')]),
    **plain(f'{P}_booking', {
        'confirm.0': ('Confirm', 'Confirmer'), 'confirm.1': ('Confirm booking ID %s', 'Confirmer la réservation ID %s'),
        'refuse.0': ('Refuse', 'Refuser'), 'refuse.1': ('Refuse booking ID %s', 'Refuser la réservation ID %s'),
        'cancel.0': ('Cancel', 'Annuler'), 'cancel.1': ('Cancel booking ID %s', 'Annuler la réservation ID %s'),
    }),
})
for t in ('tl_user', 'tl_user_group'):
    LABELS[t] = {
        **fields(t, [
            ('wem_planning_plannings', 'Plannings', 'Plannings this account can see.', 'Plannings', 'Plannings visibles par ce compte.'),
            ('wem_planning_planningp', 'Planning rights', 'What this account may do on plannings, types and resources.', 'Droits sur les plannings', 'Ce que ce compte peut faire sur les plannings, types et ressources.'),
            ('wem_planning_resources', 'Resources', 'Resources whose bookings this account can see.', 'Ressources', 'Ressources dont ce compte voit les réservations.'),
            ('wem_planning_bookingp', 'Booking rights', 'What this account may do on bookings.', 'Droits sur les réservations', 'Ce que ce compte peut faire sur les réservations.'),
        ]),
        f'{t}.wem_planning_legend': ('Planning rights', 'Droits planning'),
    }
