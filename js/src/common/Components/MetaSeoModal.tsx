import Form from 'flarum/common/components/Form';
import app from 'flarum/common/app';
import { IFormModalAttrs } from 'flarum/common/components/FormModal';
import FormModal from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import Switch from 'flarum/common/components/Switch';
import Select from 'flarum/common/components/Select';
import Link from 'flarum/common/components/Link';
import Stream from 'flarum/common/utils/Stream';
import Alert from 'flarum/common/components/Alert';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Icon from 'flarum/common/components/Icon';
import ItemList from 'flarum/common/utils/ItemList';
import classList from 'flarum/common/utils/classList';
import extractText from 'flarum/common/utils/extractText';
import type Mithril from 'mithril';

import SeoMeta, { SeoImageSource } from '../Models/SeoMeta';
import countKeywords from '../../admin/utils/countKeywords';

export interface MetaSeoModalAttrs extends IFormModalAttrs {
  object?: {
    seoMeta?: () => SeoMeta;
  };
  objectType?: string;
  objectId?: string | number;
}

export default class MetaSeoModal extends FormModal<MetaSeoModalAttrs> {
  initialized = true;
  initialLoading = false;
  loading = false;
  hasChanges = false;
  closeText: Mithril.Children = app.translator.trans('fof-seo.forum.meta_seo.close.close');
  closeInfoText: Mithril.Children = null;

  enableCustomTwitter = false;
  enableCustomOpenGraph = false;
  wasManaged = true;
  seoTagsOpened = false;

  // Lazily-loaded fof/upload modules, when that (optional) extension is enabled.
  fofUpload: { Uploader: any; FileManagerModal: any } | null = null;

  meta?: SeoMeta;

  autoUpdateData!: Stream<boolean>;
  metaTitle!: Stream<string | null>;
  description!: Stream<string | null>;
  keywords!: Stream<string | null>;
  robotsNoindex!: Stream<boolean>;
  robotsNofollow!: Stream<boolean>;
  robotsNoarchive!: Stream<boolean>;
  robotsNoimageindex!: Stream<boolean>;
  robotsNosnippet!: Stream<boolean>;
  includeReplies!: Stream<boolean | null>;
  twitterTitle!: Stream<string | null>;
  twitterDescription!: Stream<string | null>;
  twitterImage!: Stream<string | null>;
  twitterImageSource!: Stream<SeoImageSource>;
  openGraphTitle!: Stream<string | null>;
  openGraphDescription!: Stream<string | null>;
  openGraphImage!: Stream<string | null>;
  openGraphImageSource!: Stream<SeoImageSource>;
  estimatedReadingTime!: Stream<number | null>;
  createdAt!: Stream<Date | null>;
  updatedAt!: Stream<Date | null>;

  oninit(vnode: Mithril.Vnode<MetaSeoModalAttrs, this>) {
    super.oninit(vnode);

    this.loadFoFUpload();

    if (this.attrs.object) {
      if (!this.attrs.object.seoMeta) {
        this.initialized = false;

        app.alerts.show(
          Alert,
          {
            type: 'error',
            title: app.translator.trans('fof-seo.forum.meta_seo.unsupported_object.title'),
            controls: [
              <Link
                className="Button Button--link"
                external={true}
                href="https://github.com/FriendsOfFlarum/seo/blob/2.x/docs/developers/seometa-objects.md"
                target="_blank"
              >
                {app.translator.trans('fof-seo.forum.meta_seo.unsupported_object.docs_link')}
              </Link>,
            ],
          },
          app.translator.trans('fof-seo.forum.meta_seo.unsupported_object.body')
        );

        setTimeout(() => this.hide(), 100);
        return;
      }

      this.meta = this.attrs.object.seoMeta();
    } else {
      this.initializeLoad();
    }

    this.initializeData();
  }

  initializeData() {
    if (!this.meta) return;

    const meta = this.meta;

    this.autoUpdateData = Stream(meta.autoUpdateData());
    this.wasManaged = meta.autoUpdateData() === true;

    this.metaTitle = Stream(meta.title());
    this.description = Stream(meta.description());
    this.keywords = Stream(meta.keywords());
    this.robotsNoindex = Stream(meta.robotsNoindex());
    this.robotsNofollow = Stream(meta.robotsNofollow());
    this.robotsNoarchive = Stream(meta.robotsNoarchive());
    this.robotsNoimageindex = Stream(meta.robotsNoimageindex());
    this.robotsNosnippet = Stream(meta.robotsNosnippet());
    this.includeReplies = Stream(meta.includeReplies());
    this.twitterTitle = Stream(meta.twitterTitle());
    this.twitterDescription = Stream(meta.twitterDescription());
    this.twitterImage = Stream(meta.twitterImage());
    this.twitterImageSource = Stream(meta.twitterImageSource());
    this.openGraphTitle = Stream(meta.openGraphTitle());
    this.openGraphDescription = Stream(meta.openGraphDescription());
    this.openGraphImage = Stream(meta.openGraphImage());
    this.openGraphImageSource = Stream(meta.openGraphImageSource());
    this.estimatedReadingTime = Stream(meta.estimatedReadingTime());
    this.createdAt = Stream(meta.createdAt());
    this.updatedAt = Stream(meta.updatedAt());

    this.enableCustomTwitter = this.twitterTitle() !== null || this.twitterDescription() !== null || this.twitterImageSource() !== 'auto';

    this.enableCustomOpenGraph = this.openGraphTitle() !== null || this.openGraphDescription() !== null;
  }

  title() {
    return app.translator.trans('fof-seo.forum.meta_seo.title');
  }

  className() {
    return 'Modal Modal-SEO-settings';
  }

  initializeLoad() {
    this.initialLoading = true;

    app.store
      .find<SeoMeta>('seo_meta', `${this.attrs.objectType}-${this.attrs.objectId}`)
      .then((data) => {
        this.meta = data;
        this.initialLoading = false;
        this.initializeData();
      })
      .then(
        () => m.redraw(),
        // The request has already shown its error alert.
        () => this.hide()
      );
  }

  content() {
    if (!this.initialized || this.initialLoading) {
      return (
        <div>
          <LoadingIndicator />
        </div>
      );
    }

    return (
      <div>
        <div className="Modal-body" onkeyup={() => this.updateHasChanges()}>
          <Form>{this.fields().toArray(true)}</Form>
        </div>
        <div style="padding: 25px 30px; text-align: center;">
          {this.closeInfoText && (
            <div style="margin-bottom: 15px; font-size: 12px;">
              <b>{app.translator.trans('fof-seo.forum.meta_seo.note_prefix')}</b> {this.closeInfoText}
            </div>
          )}
          {this.closeDialogButton()}
        </div>
      </div>
    );
  }

  fields(): ItemList<Mithril.Children> {
    const items = new ItemList<Mithril.Children>();

    items.add('autoUpdate', this.autoUpdateField(), 100);
    items.add('metaTitle', this.metaTitleField(), 95);
    items.add('metaDescription', this.metaDescriptionField(), 90);
    items.add('keywords', this.keywordsField(), 85);
    items.add('image', this.imageField(), 80);
    items.add('robots', this.robotsField(), 75);

    if (this.meta?.objectType() === 'discussions') {
      items.add('includeReplies', this.includeRepliesField(), 72);
    }

    items.add('readingTime', this.readingTimeField(), 70);
    items.add('twitter', this.twitterField(), 65);

    if (this.enableCustomTwitter) {
      items.add('twitterTitle', this.twitterTitleField(), 60);
      items.add('twitterDescription', this.twitterDescriptionField(), 55);
      items.add('twitterImage', this.twitterImageField(), 50);
    }

    items.add('openGraph', this.openGraphField(), 45);

    if (this.enableCustomOpenGraph) {
      items.add('openGraphTitle', this.openGraphTitleField(), 40);
      items.add('openGraphDescription', this.openGraphDescriptionField(), 35);
    }

    return items;
  }

  autoUpdateField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.auto_update.label')}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.auto_update.help')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <Switch
              state={this.autoUpdateData()}
              onchange={(value: boolean) => {
                this.autoUpdateData(value);
                this.updateHasChanges();
              }}
            >
              {app.translator.trans('fof-seo.forum.meta_seo.auto_update.switch')}
            </Switch>
          </div>
        </div>
      </div>
    );
  }

  metaTitleField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.meta_title.label')}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.meta_title.help')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <input
              className="FormControl"
              bidi={this.metaTitle}
              placeholder={extractText(app.translator.trans('fof-seo.forum.meta_seo.meta_title.placeholder'))}
              disabled={this.autoUpdateData()}
            />
            {this.autoUpdateData() && (
              <div className="ManagedText">
                <Icon name="fas fa-check" /> {app.translator.trans('fof-seo.forum.meta_seo.managed')}
              </div>
            )}
          </div>
        </div>
      </div>
    );
  }

  metaDescriptionField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.meta_description.label')}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.meta_description.help')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <textarea
              className="FormControl"
              bidi={this.description}
              placeholder={extractText(app.translator.trans('fof-seo.forum.meta_seo.keywords.placeholder'))}
              disabled={this.autoUpdateData()}
            />
            {this.autoUpdateData() && (
              <div className="ManagedText">
                <Icon name="fas fa-check" /> {app.translator.trans('fof-seo.forum.meta_seo.managed')}
              </div>
            )}
          </div>
        </div>
      </div>
    );
  }

  keywordsField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.keywords.label')}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.keywords.help')}</div>
        </div>
        <div className="SeoItemContent">
          <textarea
            className="FormControl"
            bidi={this.keywords}
            placeholder={extractText(app.translator.trans('fof-seo.forum.meta_seo.keywords.placeholder'))}
          />
          <div className={classList('SeoItemContent-helpertext', countKeywords(this.keywords() ?? '') == false && 'invalid')}>
            <b>{app.translator.trans('fof-seo.forum.meta_seo.keywords.comma_note')}</b>{' '}
            {app.translator.trans('fof-seo.forum.meta_seo.keywords.example')}
          </div>
        </div>
      </div>
    );
  }

  imageField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.image.label')}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.image.help')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <input
              className="FormControl"
              bidi={this.openGraphImage}
              placeholder={extractText(app.translator.trans('fof-seo.forum.meta_seo.image.placeholder'))}
              disabled={this.autoUpdateData() && this.openGraphImageSource() === 'auto'}
            />
            {this.autoUpdateData() && this.openGraphImageSource() !== 'custom' && (
              <div className="ManagedText">
                <Icon name="fas fa-check" /> {app.translator.trans('fof-seo.forum.meta_seo.managed')}
              </div>
            )}
            {!this.autoUpdateData() &&
              this.returnFoFUploadButton((fileUrl: string) => {
                this.openGraphImage(fileUrl);
                this.openGraphImageSource('fof-upload');
              })}
            {this.openGraphImageSource() !== 'auto' && this.openGraphImageSource() !== 'custom' && (
              <div className="SeoItemContent-helpertext">
                {app.translator.trans('fof-seo.forum.meta_seo.image.managed_by', {
                  source: this.openGraphImageSource(),
                })}
              </div>
            )}
          </div>
        </div>
      </div>
    );
  }

  robotsField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.robots.label')}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.robots.help')}</div>
        </div>
        <div className="SeoItemContent">
          <div className={classList('SeoTags-dropdown-container', this.seoTagsOpened && 'SeoTags-dropdown-open')}>
            <div className="SeoTags" onclick={() => (this.seoTagsOpened = !this.seoTagsOpened)}>
              {this.returnTag(
                !this.robotsNoindex(),
                app.translator.trans('fof-seo.forum.meta_seo.robots.tags.indexing_allowed'),
                app.translator.trans('fof-seo.forum.meta_seo.robots.tags.indexing_not_allowed')
              )}
              {this.returnTag(
                !this.robotsNofollow(),
                app.translator.trans('fof-seo.forum.meta_seo.robots.tags.follow_allowed'),
                app.translator.trans('fof-seo.forum.meta_seo.robots.tags.follow_not_allowed')
              )}
              {this.robotsNoarchive() && this.returnTag(false, '', app.translator.trans('fof-seo.forum.meta_seo.robots.tags.archive_not_allowed'))}
              {this.robotsNoimageindex() &&
                this.returnTag(false, '', app.translator.trans('fof-seo.forum.meta_seo.robots.tags.imageindex_not_allowed'))}
              {this.robotsNosnippet() && this.returnTag(false, '', app.translator.trans('fof-seo.forum.meta_seo.robots.tags.snippet_not_allowed'))}
            </div>
            <div className="SeoTags-dropdown">
              <Switch
                state={!this.robotsNoindex()}
                onchange={(value: boolean) => {
                  this.robotsNoindex(!value);
                  this.updateHasChanges();
                }}
              >
                {app.translator.trans('fof-seo.forum.meta_seo.robots.switch.indexing')}
              </Switch>
              <Switch
                state={!this.robotsNofollow()}
                onchange={(value: boolean) => {
                  this.robotsNofollow(!value);
                  this.updateHasChanges();
                }}
              >
                {app.translator.trans('fof-seo.forum.meta_seo.robots.switch.follow')}
              </Switch>
              <Switch
                state={this.robotsNoarchive()}
                onchange={(value: boolean) => {
                  this.robotsNoarchive(value);
                  this.updateHasChanges();
                }}
              >
                {app.translator.trans('fof-seo.forum.meta_seo.robots.switch.noarchive')}
              </Switch>
              <Switch
                state={this.robotsNoimageindex()}
                onchange={(value: boolean) => {
                  this.robotsNoimageindex(value);
                  this.updateHasChanges();
                }}
              >
                {app.translator.trans('fof-seo.forum.meta_seo.robots.switch.noimageindex')}
              </Switch>
              <Switch
                state={this.robotsNosnippet()}
                onchange={(value: boolean) => {
                  this.robotsNosnippet(value);
                  this.updateHasChanges();
                }}
              >
                {app.translator.trans('fof-seo.forum.meta_seo.robots.switch.nosnippet')}
              </Switch>
            </div>
          </div>
        </div>
      </div>
    );
  }

  includeRepliesField(): Mithril.Children {
    const includeReplies = this.includeReplies() ?? null;
    const label = app.translator.trans('fof-seo.forum.meta_seo.include_replies.label');

    return (
      <div className="SeoItemContainer SeoIncludeReplies">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{label}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.include_replies.help')}</div>
        </div>
        <div className="SeoItemContent">
          <Select
            aria-label={extractText(label)}
            value={includeReplies === null ? 'default' : includeReplies ? 'include' : 'exclude'}
            options={{
              default: extractText(app.translator.trans('fof-seo.forum.meta_seo.include_replies.options.default')),
              include: extractText(app.translator.trans('fof-seo.forum.meta_seo.include_replies.options.include')),
              exclude: extractText(app.translator.trans('fof-seo.forum.meta_seo.include_replies.options.exclude')),
            }}
            onchange={(value: 'default' | 'include' | 'exclude') => {
              this.includeReplies(value === 'default' ? null : value === 'include');
              this.updateHasChanges();
            }}
          />
        </div>
      </div>
    );
  }

  readingTimeField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.reading_time.label')}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.reading_time.help')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <input
              className="FormControl"
              bidi={this.estimatedReadingTime}
              placeholder={extractText(app.translator.trans('fof-seo.forum.meta_seo.reading_time.placeholder'))}
              type="number"
              disabled={this.autoUpdateData()}
            />
            {this.autoUpdateData() && (
              <div className="ManagedText">
                <Icon name="fas fa-check" /> {app.translator.trans('fof-seo.forum.meta_seo.managed')}
              </div>
            )}
          </div>
        </div>
      </div>
    );
  }

  twitterField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.twitter.label')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <Switch
              state={!this.enableCustomTwitter}
              onchange={(value: boolean) => (this.enableCustomTwitter = !value)}
              disabled={this.autoUpdateData()}
            >
              {app.translator.trans('fof-seo.forum.meta_seo.twitter.auto_switch')}
            </Switch>
            {this.autoUpdateData() && (
              <div className="ManagedText">
                <Icon name="fas fa-check" /> {app.translator.trans('fof-seo.forum.meta_seo.managed')}
              </div>
            )}
          </div>
        </div>
      </div>
    );
  }

  twitterTitleField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.twitter.title')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <input className="FormControl" bidi={this.twitterTitle} placeholder={this.metaTitle() ?? ''} disabled={this.autoUpdateData()} />
          </div>
        </div>
      </div>
    );
  }

  twitterDescriptionField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.twitter.description')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <textarea
              className="FormControl"
              bidi={this.twitterDescription}
              placeholder={this.description() ?? ''}
              disabled={this.autoUpdateData()}
            />
          </div>
        </div>
      </div>
    );
  }

  twitterImageField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.twitter.image.label')}</div>
          <div className="helpText">{app.translator.trans('fof-seo.forum.meta_seo.twitter.image.help')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <input
              className="FormControl"
              bidi={this.twitterImage}
              placeholder={this.openGraphImage() ?? extractText(app.translator.trans('fof-seo.forum.meta_seo.image.placeholder'))}
              disabled={this.autoUpdateData() && this.twitterImage() === 'auto'}
            />
            {this.returnFoFUploadButton((fileUrl: string) => {
              this.twitterImage(fileUrl);
              this.twitterImageSource('fof-upload');
            })}
            {this.twitterImageSource() !== 'auto' && this.twitterImageSource() !== 'custom' && (
              <div className="SeoItemContent-helpertext">
                {app.translator.trans('fof-seo.forum.meta_seo.image.managed_by', {
                  source: this.twitterImageSource(),
                })}
                -{' '}
                <a
                  href="#"
                  onclick={(e: Event) => {
                    e.preventDefault();

                    this.twitterImage(null);
                    this.twitterImageSource('auto');
                    this.updateHasChanges();
                  }}
                >
                  {app.translator.trans('fof-seo.forum.meta_seo.twitter.image.reset')}
                </a>
              </div>
            )}
          </div>
        </div>
      </div>
    );
  }

  openGraphField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.og.label')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <Switch
              state={!this.enableCustomOpenGraph}
              onchange={(value: boolean) => (this.enableCustomOpenGraph = !value)}
              disabled={this.autoUpdateData()}
            >
              {app.translator.trans('fof-seo.forum.meta_seo.og.auto_switch')}
            </Switch>
            {this.autoUpdateData() && (
              <div className="ManagedText">
                <Icon name="fas fa-check" /> {app.translator.trans('fof-seo.forum.meta_seo.managed')}
              </div>
            )}
          </div>
        </div>
      </div>
    );
  }

  openGraphTitleField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.og.title')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <input className="FormControl" bidi={this.openGraphTitle} placeholder={this.metaTitle() ?? ''} disabled={this.autoUpdateData()} />
          </div>
        </div>
      </div>
    );
  }

  openGraphDescriptionField(): Mithril.Children {
    return (
      <div className="SeoItemContainer">
        <div className="SeoItemInfo">
          <div className="SeoItemInfo-title">{app.translator.trans('fof-seo.forum.meta_seo.og.description.label')}</div>
        </div>
        <div className="SeoItemContent">
          <div className="ManagedContainer">
            <textarea
              className="FormControl"
              bidi={this.openGraphDescription}
              placeholder={this.description() ?? ''}
              disabled={this.autoUpdateData()}
            />
          </div>
        </div>
      </div>
    );
  }

  /**
   * Lazily load the fof/upload modules when that (optional) extension is enabled.
   *
   * Flarum 2.0 exposes other extensions' modules through the `ext:` scheme, which
   * resolves to async (externalised) imports — so we load them up front and redraw
   * once they're available rather than `require()`-ing synchronously during render.
   */
  loadFoFUpload() {
    if (this.fofUpload || !('fof-upload' in (flarum as any).extensions)) {
      return;
    }

    Promise.all([import('ext:fof/upload/forum/handler/Uploader'), import('ext:fof/upload/forum/components/FileManagerModal')]).then(
      ([uploader, fileManagerModal]) => {
        this.fofUpload = {
          Uploader: uploader.default,
          FileManagerModal: fileManagerModal.default,
        };

        m.redraw();
      }
    );
  }

  returnFoFUploadButton(onSelect: (fileUrl: string) => void): Mithril.Children {
    if (!this.fofUpload || !app.forum.attribute('fof-upload.canUpload')) {
      return null;
    }

    const { Uploader, FileManagerModal } = this.fofUpload;

    const uploader = new Uploader();

    return (
      <Button
        className="UploadButton Button"
        onclick={async () => {
          app.modal.show(
            FileManagerModal,
            {
              uploader: uploader,
              onSelect: (files: Array<string | number>) => {
                const file = app.store.getById<any>('files', files[0] as any);

                onSelect(file.url());
                this.updateHasChanges();
              },
            },
            true
          );
        }}
      >
        {app.translator.trans('fof-seo.forum.meta_seo.image.upload')}
      </Button>
    );
  }

  returnTag(isEnabled: boolean, enabledText: Mithril.Children, disabledText: Mithril.Children) {
    return <div className={classList('SeoTag', !isEnabled && 'SeoTagDisabled')}>{isEnabled ? enabledText : disabledText}</div>;
  }

  closeDialogButton() {
    return (
      <Button type="submit" className="Button Button--primary" loading={this.loading}>
        {this.closeText}
      </Button>
    );
  }

  updateHasChanges() {
    this.closeText = app.translator.trans(
      !this.wasManaged && this.autoUpdateData() ? 'fof-seo.forum.meta_seo.close.save_autofill' : 'fof-seo.forum.meta_seo.close.save'
    );

    if (!this.wasManaged && this.autoUpdateData()) {
      this.closeInfoText = app.translator.trans('fof-seo.forum.meta_seo.close.autofill_info');
    }

    this.hasChanges = true;
  }

  submitData(): Record<string, any> {
    const data: Record<string, any> = {};

    data.autoUpdateData = this.autoUpdateData();

    data.title = this.metaTitle();
    data.description = this.description();

    if (this.keywords() !== '') {
      data.keywords = this.keywords() ?? null;
    }

    data.robotsNoindex = this.robotsNoindex();
    data.robotsNofollow = this.robotsNofollow();
    data.robotsNoarchive = this.robotsNoarchive();
    data.robotsNoimageindex = this.robotsNoimageindex();
    data.robotsNosnippet = this.robotsNosnippet();
    data.includeReplies = this.includeReplies() ?? null;

    if (this.twitterTitle() !== '') {
      data.twitterTitle = this.twitterTitle() ?? null;
    }

    if (this.twitterDescription() !== '') {
      data.twitterDescription = this.twitterDescription() ?? null;
    }

    if (this.twitterImage() !== '') {
      data.twitterImage = this.twitterImage();
    }

    if (this.twitterImageSource() !== 'auto') {
      data.twitterImageSource = this.twitterImageSource() ?? null;
    }

    if (this.openGraphTitle() !== '') {
      data.openGraphTitle = this.openGraphTitle() ?? null;
    }

    if (this.openGraphDescription() !== '') {
      data.openGraphDescription = this.openGraphDescription() ?? null;
    }

    if (this.openGraphImage() !== '') {
      data.openGraphImage = this.openGraphImage() ?? null;
    }

    if (this.openGraphImageSource() !== 'auto') {
      data.openGraphImageSource = this.openGraphImageSource() ?? null;
    }

    const ert = this.estimatedReadingTime();
    if (ert !== null && String(ert) !== '') {
      data.estimatedReadingTime = ert;
    }

    return data;
  }

  onsubmit(e: SubmitEvent) {
    e.preventDefault();

    if (!this.hasChanges) {
      this.hide();
      return;
    }

    this.loading = true;

    this.meta!.save(this.submitData())
      .then(() => {
        app.alerts.show({ type: 'success' }, app.translator.trans('fof-seo.forum.meta_seo.saved'));
        this.hide();
      })
      .catch((err: Error) => {
        console.log(err);
      })
      .then(() => {
        m.redraw();
      });
  }

  onsaved() {
    this.hide();
  }
}
