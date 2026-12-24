export const messages = {
    today: 'Today', previous: 'Previous', next: 'Next', month: 'Month', week: 'Week', day: 'Day',
    allDay: 'All day', newEvent: 'New event', editEvent: 'Edit event', title: 'Title', start: 'Start', end: 'End',
    description: 'Description', color: 'Color', save: 'Save', cancel: 'Cancel', delete: 'Delete', loading: 'Loading…',
    endBeforeStart: 'The end must not be before the start.', error: 'Something went wrong. Please try again.',
};

export type Messages = typeof messages;

export const frenchMessages: Messages = {
    today: "Aujourd'hui", previous: 'Précédent', next: 'Suivant', month: 'Mois', week: 'Semaine', day: 'Jour',
    allDay: 'Journée entière', newEvent: 'Nouvel événement', editEvent: "Modifier l'événement", title: 'Titre', start: 'Début', end: 'Fin',
    description: 'Description', color: 'Couleur', save: 'Enregistrer', cancel: 'Annuler', delete: 'Supprimer', loading: 'Chargement…',
    endBeforeStart: 'La fin ne peut pas précéder le début.', error: "Une erreur s'est produite. Veuillez réessayer.",
};
