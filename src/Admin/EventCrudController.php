<?php

namespace JeanSebastienChristophe\CalendarBundle\Admin;

use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ColorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

/**
 * EasyAdmin CRUD Controller for Calendar Events
 *
 * This controller provides a full admin interface for managing calendar events.
 * It includes:
 * - CRUD operations (Create, Read, Update, Delete)
 * - Advanced filtering by title, date, and all-day status
 * - Quick action to view events in the calendar UI
 * - Search functionality
 * - Pagination
 *
 * Usage in your DashboardController:
 * ```php
 * yield MenuItem::linkToCrud('Événements', 'fa fa-calendar', Event::class);
 * ```
 *
 * Or with custom entity:
 * ```php
 * yield MenuItem::linkToCrud('Événements', 'fa fa-calendar', MyCustomEvent::class);
 * ```
 */
class EventCrudController extends AbstractCrudController
{
    /**
     * FQCN of the configured `calendar.event_class`.
     *
     * EasyAdmin calls getEntityFqcn() statically, so the value cannot be
     * injected through the constructor. CalendarBundle::boot() pushes the
     * configured class here; the bundle entity stays the fallback when the
     * bundle is used outside a booted kernel (e.g. in a unit test).
     *
     * @var class-string|null
     */
    private static ?string $entityFqcn = null;

    /**
     * @param class-string $entityFqcn
     *
     * @internal Called by {@see \JeanSebastienChristophe\CalendarBundle\CalendarBundle::boot()}
     */
    public static function setEntityFqcn(string $entityFqcn): void
    {
        self::$entityFqcn = $entityFqcn;
    }

    public static function getEntityFqcn(): string
    {
        return self::$entityFqcn ?? Event::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        $crud = $crud
            ->setEntityLabelInSingular('Événement')
            ->setEntityLabelInPlural('Événements')
            ->setPageTitle('index', 'Gestion des événements')
            ->setPageTitle('new', 'Créer un événement')
            ->setPageTitle('edit', 'Modifier l\'événement')
            ->setPageTitle('detail', 'Détails de l\'événement')
            ->setDefaultSort(['startDate' => 'DESC'])
            ->setSearchFields(['title', 'description'])
            ->setPaginatorPageSize(20)
            ->showEntityActionsInlined()
            ->setHelp('index', 'Gérez vos événements depuis cette interface ou <a href="' . $this->generateUrl('calendar_index') . '" target="_blank">visualisez-les dans le calendrier</a>');

        // Runs the voter on each entity, so the list and the detail page obey
        // the same rules as the calendar itself.
        if ($this->securityEnabled()) {
            $crud = $crud->setEntityPermission(CalendarPermissions::VIEW);
        }

        return $crud;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')
            ->hideOnForm()
            ->setLabel('ID');

        yield TextField::new('title')
            ->setLabel('Titre')
            ->setRequired(true)
            ->setMaxLength(255)
            ->setHelp('Le titre de l\'événement (max 255 caractères)');

        yield DateTimeField::new('startDate')
            ->setLabel('Date de début')
            ->setRequired(true)
            ->setFormat('dd/MM/yyyy HH:mm')
            ->renderAsNativeWidget()
            ->setHelp('Date et heure de début de l\'événement');

        yield DateTimeField::new('endDate')
            ->setLabel('Date de fin')
            ->setRequired(true)
            ->setFormat('dd/MM/yyyy HH:mm')
            ->renderAsNativeWidget()
            ->setHelp('Date et heure de fin de l\'événement');

        yield BooleanField::new('allDay')
            ->setLabel('Journée entière')
            ->renderAsSwitch(true)
            ->setHelp('Cochez si l\'événement dure toute la journée');

        yield TextareaField::new('description')
            ->setLabel('Description')
            ->setRequired(false)
            ->hideOnIndex()
            ->setNumOfRows(5)
            ->setHelp('Description détaillée de l\'événement (optionnel)');

        yield ColorField::new('color')
            ->setLabel('Couleur')
            ->setRequired(false)
            ->hideOnIndex()
            ->setHelp('Couleur d\'affichage de l\'événement dans le calendrier');

        yield DateTimeField::new('createdAt')
            ->setLabel('Créé le')
            ->hideOnForm()
            ->setFormat('dd/MM/yyyy HH:mm');

        yield DateTimeField::new('updatedAt')
            ->setLabel('Modifié le')
            ->hideOnForm()
            ->setFormat('dd/MM/yyyy HH:mm');
    }

    /**
     * Whether calendar.security is on.
     *
     * Read from the container rather than injected: EasyAdmin instantiates CRUD
     * controllers itself, and adding a constructor argument would break every
     * application already registering this one.
     */
    private function securityEnabled(): bool
    {
        return $this->container->has('parameter_bag')
            && $this->getParameter('calendar.security.enabled') === true;
    }

    public function configureActions(Actions $actions): Actions
    {
        // Action to view event in the calendar UI
        $viewInCalendar = Action::new('viewInCalendar', 'Voir dans le calendrier', 'fa fa-calendar')
            ->linkToRoute('calendar_month', function ($event): array {
                return [
                    'year' => $event->getStartDate()->format('Y'),
                    'month' => $event->getStartDate()->format('m'),
                ];
            })
            ->setHtmlAttributes(['target' => '_blank', 'title' => 'Ouvrir le calendrier à la date de cet événement']);

        // Action to edit in Turbo modal (optional, for advanced users)
        $editInModal = Action::new('editInModal', 'Modifier (modal)', 'fa fa-edit')
            ->linkToRoute('calendar_event_edit', function ($event): array {
                return ['id' => $event->getId()];
            })
            ->setHtmlAttributes([
                'data-turbo-frame' => 'event-modal',
                'title' => 'Modifier dans un modal Turbo'
            ])
            ->setCssClass('text-info');

        $actions = $actions
            // EasyAdmin's default index carries NEW, EDIT and DELETE only. The
            // reorder below places DETAIL first, so it has to exist: without
            // this line the index page throws before it ever renders.
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $viewInCalendar)
            ->add(Crud::PAGE_DETAIL, $viewInCalendar)
            ->add(Crud::PAGE_EDIT, $viewInCalendar)
            // Uncomment to enable Turbo modal editing
            // ->add(Crud::PAGE_INDEX, $editInModal)
            ->reorder(Crud::PAGE_INDEX, [Action::DETAIL, Action::EDIT, 'viewInCalendar', Action::DELETE])
            ->reorder(Crud::PAGE_DETAIL, [Action::EDIT, 'viewInCalendar', Action::DELETE, Action::INDEX]);

        // Without calendar.security the attributes match no voter, and the
        // access decision manager would deny them: only enforce when the voter
        // is actually registered.
        if (!$this->securityEnabled()) {
            return $actions;
        }

        return $actions->setPermissions([
            Action::INDEX => CalendarPermissions::VIEW,
            Action::DETAIL => CalendarPermissions::VIEW,
            Action::NEW => CalendarPermissions::CREATE,
            Action::EDIT => CalendarPermissions::EDIT,
            Action::DELETE => CalendarPermissions::DELETE,
        ]);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(TextFilter::new('title')->setLabel('Titre'))
            ->add(DateTimeFilter::new('startDate')->setLabel('Date de début'))
            ->add(DateTimeFilter::new('endDate')->setLabel('Date de fin'))
            ->add(BooleanFilter::new('allDay')->setLabel('Journée entière'));
    }
}
