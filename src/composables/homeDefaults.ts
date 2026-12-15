import { t } from '@nextcloud/l10n'
import type { HomeConfig } from '../Types/appSettings.types.ts'
import type { HeroRoute } from '../Types/appSettings.types.ts'
import type { OrganizationType } from '../Types/experience.types'
import heroImg from '../assets/img/hero.jpg'
import promoImg from '../assets/img/promo.jpg'

// ------------------------------------------------------------
// Default hero routes.
//
// These reproduce the exact destinations the old hardcoded switch in
// ExperienceRenderer produced, so shipping this change is a no-op for
// existing installs. Admins can override any of them per-tenant via
// homeConfig.hero.actions[].route once the DB table lands.
// ------------------------------------------------------------
const HERO_ROUTES = {
  participate: {
    name: 'explore',
    params: { type: 'relevant' },
    query: { filter: 'for_you' },
  } as HeroRoute,

  decide: {
    name: 'explore',
    params: { type: 'relevant' },
    query: { filter: 'to_vote' },
  } as HeroRoute,

  propose: {
    name: 'home',
    params: { type: 'proposal' },
    query: { viewMode: 'create' },
  } as HeroRoute,

  debate: {
    name: 'explore',
    params: { type: 'relevant' },
    query: { filter: 'debates' },
  } as HeroRoute,
} satisfies Record<'participate' | 'decide' | 'propose' | 'debate', HeroRoute>

const municipalityDefaults: HomeConfig = {
  sections: ['hero', 'news', 'current', 'spaces', 'services', 'explore', 'agenda', 'promo'],

  hero: {
    entityName: t('agora', 'Take back your authority'),
    tagline: t('agora', "Together, let's build tomorrow"),
    title: t('agora', 'Welcome to Agora'),
    subtitle: t('agora', 'Your civic space for a more direct and participatory democracy'),
    backgroundUrl: heroImg,
    showWeather: false,
    // weather: removed — place-specific data does not belong in the seed
    actions: [
      {
        key: 'participate',
        label: t('agora', 'Participate'),
        icon: 'CheckCircle',
        color: '#16a34a',
        hint: t('agora', 'Give your opinion'),
        route: HERO_ROUTES.participate,
      },
      {
        key: 'decide',
        label: t('agora', 'Decide'),
        icon: 'Scale',
        color: '#7c3aed',
        hint: t('agora', 'Vote and deliberate'),
        route: HERO_ROUTES.decide,
      },
      {
        key: 'propose',
        label: t('agora', 'Propose'),
        icon: 'Lightbulb',
        color: '#f59e0b',
        hint: t('agora', 'Share your ideas'),
        route: HERO_ROUTES.propose,
      },
      {
        key: 'debate',
        label: t('agora', 'Debate'),
        icon: 'MessageSquare',
        color: '#0ea5e9',
        hint: t('agora', 'Exchange with others'),
        route: HERO_ROUTES.debate,
      },
    ],
  },

  sectionLabels: {
    news: t('agora', 'City news'),
    services: t('agora', 'Your online services'),
    explore: t('agora', 'Explore / Participate'),
  },

  promo: {
    title: t('agora', "Together, let's build tomorrow"),
    text: t('agora', 'Participate in the life of your community!'),
    cta: t('agora', 'Discover'),
    imageUrl: promoImg,
  },

  relevance: {
    tiers: [
      { key: 'for_you', label: t('agora', 'For you') },
      { key: 'local', label: t('agora', 'Near you') },
      { key: 'region', label: t('agora', 'Your area') },
      { key: 'public', label: t('agora', 'Discover') },
    ],
    weights: {
      owner: 100,
      participant: 60,
      space: 40,
      locality: 30,
      region: 15,
      activePhase: 20,
      new: 10,
    },
  },
}

// Resolver — unchanged
export const HOME_TEMPLATES: Record<OrganizationType, HomeConfig> = {
  municipality: municipalityDefaults,
}
export const HOME_DEFAULTS = HOME_TEMPLATES.municipality
export function getHomeTemplate(type: OrganizationType = 'municipality'): HomeConfig {
  return HOME_TEMPLATES[type] ?? HOME_TEMPLATES.municipality
}
