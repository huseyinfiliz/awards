import app from 'flarum/admin/app';
import ExtensionPage, { type ExtensionPageAttrs } from 'flarum/admin/components/ExtensionPage';
import type { TabItem } from 'flarum/common/components/Tabs';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
import AwardsTab from './AwardsTab';
import CategoriesTab from './CategoriesTab';
import NomineesTab from './NomineesTab';
import SuggestionsTab from './SuggestionsTab';
import SettingsTab from './SettingsTab';

export default class AwardsPage extends ExtensionPage {
  className() {
    return super.className() + ' AwardsAdminPage';
  }

  pageTabItems(): ItemList<TabItem> {
    const items = super.pageTabItems();

    items.add(
      'awards',
      {
        id: 'awards',
        label: app.translator.trans('huseyinfiliz-awards.admin.tabs.awards'),
        icon: 'fas fa-trophy',
      },
      100
    );
    items.add(
      'categories',
      {
        id: 'categories',
        label: app.translator.trans('huseyinfiliz-awards.admin.tabs.categories'),
        icon: 'fas fa-folder',
      },
      90
    );
    items.add(
      'nominees',
      {
        id: 'nominees',
        label: app.translator.trans('huseyinfiliz-awards.admin.tabs.nominees'),
        icon: 'fas fa-user-tie',
      },
      80
    );
    items.add(
      'suggestions',
      {
        id: 'suggestions',
        label: app.translator.trans('huseyinfiliz-awards.admin.tabs.suggestions'),
        icon: 'fas fa-lightbulb',
      },
      70
    );
    items.add(
      'settings',
      {
        id: 'settings',
        label: app.translator.trans('huseyinfiliz-awards.admin.tabs.settings'),
        icon: 'fas fa-cog',
      },
      60
    );

    return items;
  }

  pageTabContent(tab: string, vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>): Mithril.Children {
    let content: Mithril.Children;

    switch (tab) {
      case 'awards':
        content = <AwardsTab />;
        break;
      case 'categories':
        content = <CategoriesTab />;
        break;
      case 'nominees':
        content = <NomineesTab />;
        break;
      case 'suggestions':
        content = <SuggestionsTab />;
        break;
      case 'settings':
        content = <SettingsTab />;
        break;
      default:
        content = super.pageTabContent(tab, vnode);
        break;
    }

    return (
      <div className="huseyinfiliz-awards">
        <div className="AwardsPage-content">{content}</div>
      </div>
    );
  }
}
