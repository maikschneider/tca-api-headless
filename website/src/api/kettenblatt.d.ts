export interface paths {
    "/_api/headless_bootstrap": {
        parameters: {
            query?: never;
            header?: never;
            path?: never;
            cookie?: never;
        };
        /**
         * Site data for the start of a frontend
         * @description The site, its languages, its navigations and its listed settings, in the request language. The same for every visitor but for the pages the navigations show to the visitor's frontend groups.
         */
        get: operations["listHeadless_bootstrap"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/headless_llms": {
        parameters: {
            query?: never;
            header?: never;
            path?: never;
            cookie?: never;
        };
        /**
         * llms.txt of the site
         * @description The llms.txt (llmstxt.org) of the site in the request language: the website title, the description of the root page, the pages of the pages sitemap with their descriptions, and links to the API. With full=1, every page is followed by its Markdown as headless_markdown writes it (llms-full.txt). Never cached.
         */
        get: operations["listHeadless_llms"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/headless_markdown": {
        parameters: {
            query?: never;
            header?: never;
            path?: never;
            cookie?: never;
        };
        /**
         * A page as Markdown by its path
         * @description The page as headless_pages composes it, written as Markdown: same visibility, language availability and preview. Never cached. The path is resolved like the page lookup; a path without a page, or with a redirect, answers 404.
         */
        get: operations["listHeadless_markdown"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/headless_markdown/{uid}": {
        parameters: {
            query?: never;
            header?: never;
            path: {
                uid: number;
            };
            cookie?: never;
        };
        /**
         * A page as Markdown
         * @description The page as headless_pages composes it, written as Markdown: same visibility, language availability and preview. Never cached.
         */
        get: operations["showHeadless_markdown"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/headless_navigation/{uid}": {
        parameters: {
            query?: never;
            header?: never;
            path: {
                uid: number;
            };
            cookie?: never;
        };
        /** Get single HeadlessNavigation */
        get: operations["showHeadless_navigation"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/headless_pages": {
        parameters: {
            query?: never;
            header?: never;
            path?: never;
            cookie?: never;
        };
        /**
         * Look up a page by its path
         * @description Resolves the path like the frontend in the request language. An unknown path answers an empty collection, with the error page of the site when it configures one. A redirect of EXT:redirects for the path comes first: the collection is then empty and carries the redirect.
         */
        get: operations["listHeadless_pages"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/headless_pages/{uid}": {
        parameters: {
            query?: never;
            header?: never;
            path: {
                uid: number;
            };
            cookie?: never;
        };
        /** Get single HeadlessPages */
        get: operations["showHeadless_pages"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/headless_sitemap": {
        parameters: {
            query?: never;
            header?: never;
            path?: never;
            cookie?: never;
        };
        /**
         * Sitemaps of the site
         * @description The sitemap index, or with "sitemap" one page of the URLs of a sitemap, in the request language: the pages the frontend serves (EXT:seo's site settings seo.sitemap.pages.*) and the records of the record sitemaps. With format=xml as sitemap XML (sitemaps.org), whose index links to "sitemap.xml" with the same query below the language base on the frontend; XML is never cached.
         */
        get: operations["listHeadless_sitemap"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/calendar_events": {
        parameters: {
            query?: never;
            header?: never;
            path?: never;
            cookie?: never;
        };
        /** List CalendarEvent collection */
        get: operations["listCalendar_events"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
    "/_api/calendar_events/{uid}": {
        parameters: {
            query?: never;
            header?: never;
            path: {
                uid: number;
            };
            cookie?: never;
        };
        /** Get single CalendarEvent */
        get: operations["showCalendar_events"];
        put?: never;
        post?: never;
        delete?: never;
        options?: never;
        head?: never;
        patch?: never;
        trace?: never;
    };
}
export type webhooks = Record<string, never>;
export interface components {
    schemas: {
        RelationStub: {
            "@id": string;
            "@type": string;
            uid: number;
        };
        FileObject: {
            uid?: number;
            name?: string;
            extension?: string;
            publicUrl?: string | null;
            mimeType?: string;
            fileSize?: number;
            metadata?: {
                title?: string | null;
                alternative?: string | null;
                description?: string | null;
                copyright?: string | null;
            };
            width?: number;
            height?: number;
            cropVariants?: {
                [key: string]: {
                    publicUrl?: string;
                    width?: number;
                    height?: number;
                };
            };
        };
        HydraError: {
            /** @example http://www.w3.org/ns/hydra/context.jsonld */
            "@context"?: string;
            /** @example hydra:Error */
            "@type": string;
            "hydra:title": string;
            "hydra:description": string;
        };
        ValidationError: {
            /** @example http://www.w3.org/ns/hydra/context.jsonld */
            "@context"?: string;
            /** @example hydra:Error */
            "@type"?: string;
            /** @example Validation Failed */
            "hydra:title"?: string;
            "hydra:description"?: string;
            violations?: {
                propertyPath?: string;
                message?: string;
                code?: string;
            }[];
        };
        HeadlessCategoryRead: {
            /** @example HeadlessCategory */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            title?: string;
            parent?: number | null;
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessCategoryCollection: {
            "@context"?: string;
            /** @example hydra:Collection */
            "@type"?: string;
            "@id"?: string;
            "hydra:totalItems"?: number;
            "hydra:member"?: components["schemas"]["HeadlessCategoryRead"][];
            "hydra:view"?: {
                "@type"?: string;
                "hydra:first"?: string;
                "hydra:last"?: string;
                "hydra:previous"?: string | null;
                "hydra:next"?: string | null;
            };
            "hydra:search"?: {
                /** @example hydra:IriTemplate */
                "@type"?: string;
                "hydra:template"?: string;
                /** @example BasicRepresentation */
                "hydra:variableRepresentation"?: string;
                "hydra:mapping"?: {
                    /** @example IriTemplateMapping */
                    "@type"?: string;
                    variable?: string;
                    property?: string;
                    required?: boolean;
                }[];
            };
        };
        HeadlessContentTextRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "text";
            header?: string;
            header_layout?: number;
            header_position?: string;
            header_link?: components["schemas"]["HeadlessLink"] | null;
            subheader?: string;
            bodytext?: components["schemas"]["PortableText"];
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentTextmediaRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "textmedia";
            header?: string;
            header_layout?: number;
            header_position?: string;
            header_link?: components["schemas"]["HeadlessLink"] | null;
            subheader?: string;
            bodytext?: components["schemas"]["PortableText"];
            assets?: components["schemas"]["HeadlessImage"][];
            imagewidth?: number;
            imageheight?: number;
            imageborder?: number;
            imageorient?: number;
            imagecols?: number;
            image_zoom?: number;
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentTextpicRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "textpic";
            header?: string;
            header_layout?: number;
            header_position?: string;
            header_link?: components["schemas"]["HeadlessLink"] | null;
            subheader?: string;
            bodytext?: components["schemas"]["PortableText"];
            image?: components["schemas"]["HeadlessImage"][];
            imagewidth?: number;
            imageheight?: number;
            imageborder?: number;
            imageorient?: number;
            imagecols?: number;
            image_zoom?: number;
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentImageRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "image";
            header?: string;
            header_layout?: number;
            header_position?: string;
            header_link?: components["schemas"]["HeadlessLink"] | null;
            subheader?: string;
            image?: components["schemas"]["HeadlessImage"][];
            imagewidth?: number;
            imageheight?: number;
            imageborder?: number;
            imageorient?: number;
            imagecols?: number;
            image_zoom?: number;
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentHeaderRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "header";
            header?: string;
            header_layout?: number;
            header_position?: string;
            header_link?: components["schemas"]["HeadlessLink"] | null;
            subheader?: string;
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentBulletsRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "bullets";
            header?: string;
            header_layout?: number;
            header_position?: string;
            header_link?: components["schemas"]["HeadlessLink"] | null;
            subheader?: string;
            bullets_type?: number;
            bodytext?: components["schemas"]["HeadlessBulletList"];
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentTableRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "table";
            header?: string;
            header_layout?: number;
            header_position?: string;
            header_link?: components["schemas"]["HeadlessLink"] | null;
            subheader?: string;
            bodytext?: components["schemas"]["HeadlessTable"];
            table_caption?: string | null;
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            table_class?: string;
            table_header_position?: number;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentUploadsRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "uploads";
            header?: string;
            header_layout?: number;
            header_position?: string;
            header_link?: components["schemas"]["HeadlessLink"] | null;
            subheader?: string;
            media?: components["schemas"]["FileObject"][];
            target?: string;
            filelink_size?: number;
            uploads_description?: number;
            uploads_type?: number;
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentHtmlRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "html";
            header?: string;
            bodytext?: components["schemas"]["HeadlessHtml"];
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessContentShortcutRead: {
            /** @example HeadlessContent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            /**
             * @description discriminator enum property added by openapi-typescript
             * @enum {string}
             */
            CType: "shortcut";
            header?: string;
            layout?: number;
            frame_class?: string;
            space_before_class?: string;
            space_after_class?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
            /** @description The referenced content elements a visitor may see, in the order of the records field. */
            records: (components["schemas"]["HeadlessContentRead"] | components["schemas"]["HeadlessContentFallbackRead"])[];
        };
        HeadlessContentRead: components["schemas"]["HeadlessContentTextRead"] | components["schemas"]["HeadlessContentTextmediaRead"] | components["schemas"]["HeadlessContentTextpicRead"] | components["schemas"]["HeadlessContentImageRead"] | components["schemas"]["HeadlessContentHeaderRead"] | components["schemas"]["HeadlessContentBulletsRead"] | components["schemas"]["HeadlessContentTableRead"] | components["schemas"]["HeadlessContentUploadsRead"] | components["schemas"]["HeadlessContentHtmlRead"] | components["schemas"]["HeadlessContentShortcutRead"];
        HeadlessContentCollection: {
            "@context"?: string;
            /** @example hydra:Collection */
            "@type"?: string;
            "@id"?: string;
            "hydra:totalItems"?: number;
            "hydra:member"?: components["schemas"]["HeadlessContentRead"][];
            "hydra:view"?: {
                "@type"?: string;
                "hydra:first"?: string;
                "hydra:last"?: string;
                "hydra:previous"?: string | null;
                "hydra:next"?: string | null;
            };
            "hydra:search"?: {
                /** @example hydra:IriTemplate */
                "@type"?: string;
                "hydra:template"?: string;
                /** @example BasicRepresentation */
                "hydra:variableRepresentation"?: string;
                "hydra:mapping"?: {
                    /** @example IriTemplateMapping */
                    "@type"?: string;
                    variable?: string;
                    property?: string;
                    required?: boolean;
                }[];
            };
        };
        HeadlessNavigationRead: {
            /** @example HeadlessNavigation */
            "@type"?: string;
            "@id"?: string;
            uid: number;
            title?: string;
            nav_title?: string;
            slug?: string | null;
            /** @enum {integer} */
            doktype?: 1 | 3 | 4 | 199;
            previewState?: components["schemas"]["PreviewState"];
            /**
             * Format: uri
             * @description Absolute URL of the page in the request language; null for a spacer (doktype 199), which is no page to link.
             */
            url: string | null;
            /** @description Only on link pages and shortcuts (doktype 3, 4): where the frontend leads, or null when nothing there is delivered. */
            target?: components["schemas"]["HeadlessNavigationTarget"] | null;
            /** @description Whether this is the page given as "current", or a shortcut leading to it. Always false without a current page. */
            current: boolean;
            /** @description Whether this is the current page or one of its ancestors, or a shortcut leading to one of them. Always false without a current page. */
            active: boolean;
            /** @description Whether the page has subpages shown in menus, whatever the depth: on the last level, children is empty although hasSubpages may be true. */
            hasSubpages: boolean;
            /** @description Subpages shown in menus, in their order in the page tree. */
            children: components["schemas"]["HeadlessNavigationRead"][];
        };
        HeadlessNavigationCollection: {
            "@context"?: string;
            /** @example hydra:Collection */
            "@type"?: string;
            "@id"?: string;
            "hydra:totalItems"?: number;
            "hydra:member"?: components["schemas"]["HeadlessNavigationRead"][];
            "hydra:view"?: {
                "@type"?: string;
                "hydra:first"?: string;
                "hydra:last"?: string;
                "hydra:previous"?: string | null;
                "hydra:next"?: string | null;
            };
            "hydra:search"?: {
                /** @example hydra:IriTemplate */
                "@type"?: string;
                "hydra:template"?: string;
                /** @example BasicRepresentation */
                "hydra:variableRepresentation"?: string;
                "hydra:mapping"?: {
                    /** @example IriTemplateMapping */
                    "@type"?: string;
                    variable?: string;
                    property?: string;
                    required?: boolean;
                }[];
            };
        };
        HeadlessPagesRead: {
            /** @example HeadlessPages */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            title?: string;
            nav_title?: string;
            subtitle?: string;
            abstract?: string | null;
            lastUpdated?: string | null;
            layout?: number;
            backend_layout?: string;
            media?: components["schemas"]["HeadlessImage"][];
            slug?: string | null;
            seo_title?: string;
            description?: string | null;
            no_index?: number;
            no_follow?: number;
            canonical_link?: components["schemas"]["HeadlessLink"] | null;
            og_title?: string;
            og_description?: string | null;
            og_image?: components["schemas"]["FileObject"][];
            twitter_title?: string;
            twitter_description?: string | null;
            twitter_image?: components["schemas"]["FileObject"][];
            twitter_card?: string;
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            previewState?: components["schemas"]["PreviewState"];
            /** @description The pages from the site root down to this page that the frontend shows to the visitor, including pages hidden in menus. */
            breadcrumbs: components["schemas"]["HeadlessPagesBreadcrumb"][];
            /** @description The page in every language of the site, for a language switcher. */
            languages: components["schemas"]["HeadlessPagesLanguage"][];
            meta: components["schemas"]["HeadlessPagesMeta"];
            /** @description Only on link pages and shortcuts (doktype 3, 4): where the frontend leads, or null when nothing there is delivered. */
            target?: components["schemas"]["HeadlessPagesTarget"] | null;
            /** @description Content elements by region, in their order on the page. */
            regions: {
                [key: string]: (components["schemas"]["HeadlessContentRead"] | components["schemas"]["HeadlessContentFallbackRead"])[];
            };
        };
        HeadlessPagesCollection: {
            "@context"?: string;
            /** @example hydra:Collection */
            "@type"?: string;
            "@id"?: string;
            "hydra:totalItems"?: number;
            "hydra:member"?: components["schemas"]["HeadlessPagesLookup"][];
            "hydra:view"?: {
                "@type"?: string;
                "hydra:first"?: string;
                "hydra:last"?: string;
                "hydra:previous"?: string | null;
                "hydra:next"?: string | null;
            };
            "hydra:search"?: {
                /** @example hydra:IriTemplate */
                "@type"?: string;
                "hydra:template"?: string;
                /** @example BasicRepresentation */
                "hydra:variableRepresentation"?: string;
                "hydra:mapping"?: {
                    /** @example IriTemplateMapping */
                    "@type"?: string;
                    variable?: string;
                    property?: string;
                    required?: boolean;
                }[];
            };
            /** @description The page the site configures for a 404 in its errorHandling (handler "Page"), in the request language, as its show answers it. Absent when none is configured, or it is of another site, not visible or not served in the request language. */
            errorPage?: components["schemas"]["HeadlessPagesRead"];
            redirect?: components["schemas"]["HeadlessPagesRedirect"];
        };
        CalendarEventRead: {
            /** @example CalendarEvent */
            "@type"?: string;
            "@id"?: string;
            uid?: number;
            title?: string;
            starts_at?: string | null;
            description?: components["schemas"]["PortableText"];
            link?: components["schemas"]["HeadlessLink"] | null;
            image?: components["schemas"]["HeadlessImage"] | null;
            location?: {
                /** @example TxHeadlesscalendarLocation */
                "@type"?: string;
                uid?: number;
                title?: string;
            }[];
            categories?: {
                /** @example HeadlessCategory */
                "@type"?: string;
                uid?: number;
                title?: string;
                parent?: {
                    /** @example HeadlessCategory */
                    "@type"?: string;
                    uid?: number;
                    title?: string;
                    parent?: ({
                        /** @example HeadlessCategory */
                        "@type"?: string;
                        uid?: number;
                        title?: string;
                        parent?: number | null;
                    } | number) | null;
                } | null;
            }[];
            summary?: components["schemas"]["PortableText"];
            bookingUrl?: string;
            url?: string | null;
            previewState?: components["schemas"]["PreviewState"];
        };
        CalendarEventCollection: {
            "@context"?: string;
            /** @example hydra:Collection */
            "@type"?: string;
            "@id"?: string;
            "hydra:totalItems"?: number;
            "hydra:member"?: components["schemas"]["CalendarEventRead"][];
            "hydra:view"?: {
                "@type"?: string;
                "hydra:first"?: string;
                "hydra:last"?: string;
                "hydra:previous"?: string | null;
                "hydra:next"?: string | null;
            };
            "hydra:search"?: {
                /** @example hydra:IriTemplate */
                "@type"?: string;
                "hydra:template"?: string;
                /** @example BasicRepresentation */
                "hydra:variableRepresentation"?: string;
                "hydra:mapping"?: {
                    /** @example IriTemplateMapping */
                    "@type"?: string;
                    variable?: string;
                    property?: string;
                    required?: boolean;
                }[];
            };
        };
        /** @description State of a record in a preview response: what makes it invisible live and whether its content comes from a workspace version. */
        PreviewState: {
            hidden: boolean;
            starttime: string | null;
            endtime: string | null;
            /** @enum {string} */
            versionState: "live" | "new" | "changed" | "moved";
        };
        /** @description Rich text as Portable Text, see https://www.portabletext.org/specification/ */
        PortableText: (components["schemas"]["PortableTextBlock"] | components["schemas"]["PortableTextCode"] | components["schemas"]["PortableTextTable"])[];
        PortableTextBlock: {
            /** @constant */
            _type: "block";
            _key: string;
            /** @enum {string} */
            style: "normal" | "h1" | "h2" | "h3" | "h4" | "h5" | "h6" | "blockquote";
            markDefs: components["schemas"]["PortableTextLink"][];
            children: components["schemas"]["PortableTextSpan"][];
            /** @enum {string} */
            listItem?: "bullet" | "number";
            level?: number;
        };
        /** @description A code block: a pre element around a single code element. */
        PortableTextCode: {
            /** @constant */
            _type: "code";
            _key: string;
            /** @description The language of the language-* class of the code element; absent without one. */
            language?: string;
            /** @description The text of the code block, whitespace kept, never markup. */
            code: string;
        };
        /** @description A table with its rows in document order; caption is the caption of the table or the figcaption of a figure around it, absent without one. */
        PortableTextTable: {
            /** @constant */
            _type: "table";
            _key: string;
            caption?: components["schemas"]["PortableTextInline"];
            rows: components["schemas"]["PortableTextTableRow"][];
        };
        PortableTextTableRow: {
            _key: string;
            /** @description A header row (in thead). */
            header: boolean;
            cells: components["schemas"]["PortableTextTableCell"][];
        };
        PortableTextTableCell: {
            _key: string;
            /** @description A header cell (th), of a header row or column. */
            header: boolean;
            colSpan: number;
            rowSpan: number;
            markDefs: components["schemas"]["PortableTextLink"][];
            children: components["schemas"]["PortableTextSpan"][];
        };
        /** @description Text with marks and links, like the children of a block; a line break separates paragraphs. */
        PortableTextInline: {
            markDefs: components["schemas"]["PortableTextLink"][];
            children: components["schemas"]["PortableTextSpan"][];
        };
        PortableTextSpan: {
            /** @constant */
            _type: "span";
            _key: string;
            /** @description Decorators (strong, em, underline, strike-through, sup, sub, code) and markDef keys. */
            marks: string[];
            text: string;
        };
        PortableTextLink: {
            /** @constant */
            _type: "link";
            _key: string;
            /**
             * Format: uri
             * @description Absolute http(s), mailto or tel URL.
             */
            href: string;
            /** @description Link target such as "_blank"; null when not set. */
            target: string | null;
            /** @description Link title; null when not set. */
            title: string | null;
        };
        /** @description HTML as entered by the editor, neither escaped nor sanitized. */
        HeadlessHtml: string;
        /** @description One entry per line; terms and definitions for a definition list (bullets_type 2). */
        HeadlessBulletList: string[] | {
            term: string;
            definition: string;
        }[];
        HeadlessTable: {
            /** @description Header row; empty without one. */
            head: string[];
            body: string[][];
            /** @description Footer row; empty without one. */
            foot: string[];
        };
        HeadlessBootstrapRead: {
            site: components["schemas"]["HeadlessBootstrapSite"];
            /** @description The enabled languages of the site. */
            languages: components["schemas"]["HeadlessBootstrapLanguage"][];
            /** @description The navigations of the site setting tca_api_headless.bootstrap.navigations, by name. */
            navigations: Record<string, never>;
            /** @description The site settings listed in tca_api_headless.bootstrap.settings, by key; null when not set. */
            settings: Record<string, never>;
        };
        HeadlessBootstrapSite: {
            identifier: string;
            rootPageId: number;
            /** @description Website title of the request language, else of the site; null without one. */
            websiteTitle: string | null;
            /**
             * Format: uri
             * @description Absolute base URL of the site on the frontend (site setting tca_api_headless.frontendBase), else the site base.
             */
            frontendBase: string;
        };
        HeadlessBootstrapLanguage: {
            languageId: number;
            /** @description Locale of the site language, e.g. "de-DE". */
            locale: string;
            hreflang: string;
            title: string;
            navigationTitle: string;
            /**
             * Format: uri
             * @description Absolute base URL of the language on the frontend, with a trailing slash.
             */
            base: string;
            /** @description Language ids the language falls back to, in order. */
            fallbacks: number[];
        };
        HeadlessPagesBreadcrumb: {
            uid: number;
            title: string;
            /** @description Navigation title; empty when the page has none. */
            nav_title: string;
            /**
             * Format: uri
             * @description Absolute URL of the page in the request language.
             */
            url: string;
            doktype: number;
        };
        HeadlessPagesNotFound: {
            /** @description The page the site configures for a 404 in its errorHandling (handler "Page"), in the request language, as its show answers it. Absent when none is configured, or it is of another site, not visible or not served in the request language. */
            errorPage?: components["schemas"]["HeadlessPagesRead"];
        } & components["schemas"]["HydraError"];
        HeadlessImage: {
            uid: number;
            name: string;
            extension: string;
            /**
             * Format: uri
             * @description Absolute URL of the original file; null for a file in a non-public storage.
             */
            publicUrl: string | null;
            mimeType: string;
            fileSize: number;
            metadata: {
                title: string | null;
                alternative: string | null;
                description: string | null;
                copyright: string | null;
            };
            /** @description Per crop variant: the image to render. Empty for a file that is not an image. */
            variants: {
                [key: string]: components["schemas"]["HeadlessImageVariant"];
            };
            /** @description How to play a video, audio or online media file; null for any other file. */
            media: components["schemas"]["HeadlessVideo"] | components["schemas"]["HeadlessAudio"] | components["schemas"]["HeadlessExternalMedia"] | null;
        };
        HeadlessVideo: {
            /** @constant */
            type: "video";
            sources: {
                /** Format: uri */
                url: string;
                mimeType: string;
            }[];
            /**
             * Format: uri
             * @description Absolute URL of the poster image; null unless a video poster provider has one.
             */
            poster: string | null;
            autoplay: boolean;
            loop: boolean;
            /** @description Always true for an autoplaying video. */
            muted: boolean;
            controls: boolean;
        };
        HeadlessAudio: {
            /** @constant */
            type: "audio";
            sources: {
                /** Format: uri */
                url: string;
                mimeType: string;
            }[];
            autoplay: boolean;
            loop: boolean;
            muted: boolean;
            controls: boolean;
        };
        HeadlessExternalMedia: {
            /** @constant */
            type: "external";
            /** @description The file extension of the online media helper, e.g. "youtube" or "vimeo". */
            provider: string;
            /** @description The media id at the provider. */
            id: string;
            /**
             * Format: uri
             * @description The media on the provider's website.
             */
            url: string;
            /**
             * Format: uri
             * @description The provider's player. Loading it is a request to the provider: ask for consent and allow it in the CSP first.
             */
            embedUrl: string;
        };
        HeadlessImageVariant: {
            fallback: {
                /**
                 * Format: uri
                 * @description In the format of the original, at most as wide as the image profile allows.
                 */
                url: string;
                width: number;
                height: number;
            };
            /** @description One source per format of the image profile the graphics backend can write; none for vector images. */
            sources: {
                /** @enum {string} */
                format: "webp" | "avif";
                srcset: {
                    /** Format: uri */
                    url: string;
                    width: number;
                }[];
            }[];
        };
        HeadlessPagesLanguage: {
            languageId: number;
            /** @description Locale of the site language, e.g. "de-DE". */
            locale: string;
            hreflang: string;
            /** @description Title of the site language. */
            title: string;
            /** @description Absolute URL of the page in this language; null when it is not available. */
            url: string | null;
            /** @description Whether the frontend serves the page in this language, translated or as a fallback. */
            available: boolean;
            /** @description Whether this is the request language. */
            active: boolean;
        };
        HeadlessLink: {
            /**
             * Format: uri
             * @description Absolute http(s), mailto or tel URL.
             */
            href: string;
            /** @description Link target such as "_blank"; null when not set. */
            target: string | null;
            /** @description Link title; null when not set. */
            title: string | null;
        };
        HeadlessNavigationTarget: {
            /** @description uid of the target page in the default language; null for a URL outside the site: an external link or a page of another site. */
            uid: number | null;
            /**
             * Format: uri
             * @description Absolute URL the frontend leads to, a page in the request language.
             */
            url: string;
        };
        /** @description The title resolved by the page title providers: in the path lookup the title of the URL, which a provider may take from the record of a route (e.g. a detail page). */
        HeadlessPagesTitle: {
            /** @description The first title a page title provider returns, e.g. seo_title, else title; empty when none does. */
            page: string;
            /** @description The document title (<title>): the page title joined with the website title of the site language by the site settings tca_api_headless.pageTitle.*. TypoScript title options (e.g. config.noPageTitle) are not applied. */
            document: string;
        };
        HeadlessPagesMeta: {
            title: components["schemas"]["HeadlessPagesTitle"];
            /** @enum {string} */
            robots: "index,follow" | "index,nofollow" | "noindex,follow" | "noindex,nofollow";
            /** @description Absolute canonical URL; null when the page must not be indexed. */
            canonical: string | null;
            /** @description schema.org WebPage as JSON-LD. */
            schema: {
                /** @constant */
                "@context": "https://schema.org";
                /** @constant */
                "@type": "WebPage";
                /** Format: uri */
                url: string;
                name: string;
                inLanguage: string;
                description?: string;
                /** @description The website in the request language. */
                isPartOf: {
                    /** @constant */
                    "@type": "WebSite";
                    /**
                     * Format: uri
                     * @description Base of the request language.
                     */
                    url: string;
                    /** @description Website title of the site language, else of the site; left out without one. */
                    name?: string;
                    inLanguage: string;
                };
                /** @description The breadcrumbs of the page, from the site root down to the page. */
                breadcrumb: {
                    /** @constant */
                    "@type": "BreadcrumbList";
                    itemListElement: {
                        /** @constant */
                        "@type": "ListItem";
                        position: number;
                        /** @description nav_title of the breadcrumb, else its title. */
                        name: string;
                        /** Format: uri */
                        item: string;
                    }[];
                };
            };
            /** @description hreflang alternates as the frontend renders them with EXT:seo: the translated versions and x-default for the default language; none for a single one. */
            alternates: {
                /** @description hreflang of a site language, or "x-default". */
                hreflang: string;
                /** Format: uri */
                href: string;
            }[];
            /** @description The Twitter card tags as EXT:seo renders them; null or empty for a tag it does not render. */
            twitter: {
                /** @description twitter_card (core: "summary" or "summary_large_image"); without it "summary" once the page renders any Open Graph or Twitter tag. */
                card: string | null;
                /** @description twitter_title */
                title: string | null;
                /** @description twitter_description */
                description: string | null;
                /** @description twitter_image, processed like og_image. */
                images: {
                    /** Format: uri */
                    url: string;
                    alt: string | null;
                }[];
            };
        };
        HeadlessPagesTarget: {
            /** @description uid of the target page in the default language; null for a URL outside the site: an external link or a page of another site. */
            uid: number | null;
            /**
             * Format: uri
             * @description Absolute URL the frontend leads to, a page in the request language.
             */
            url: string;
        };
        /** @description The page found at the path; fetch the page itself by its uid. */
        HeadlessPagesLookup: {
            "@type": string;
            "@id": string;
            /** @description uid of the page in the default language. */
            uid: number;
            title: components["schemas"]["HeadlessPagesTitle"];
            previewState?: components["schemas"]["PreviewState"];
            /** @description The route arguments of the path by plugin content type (CType), only those each plugin allows; left out without any. */
            plugins?: {
                /** @description The arguments of the route in namespace "tx_headlesscalendar_events" that the plugin allows. */
                headlesscalendar_events?: {
                    /** @enum {string} */
                    action?: "list";
                    currentPage?: number;
                };
                /** @description The arguments of the route in namespace "tx_headlesscalendar_eventdetail" that the plugin allows. */
                headlesscalendar_eventdetail?: {
                    /** @enum {string} */
                    controller?: "Event";
                    /** @enum {string} */
                    action?: "show";
                    /** @description The record to fetch from its resource, which decides whether the visitor may see it. */
                    event?: {
                        /** @constant */
                        "@type": "CalendarEvent";
                        "@id": string;
                        uid: number;
                    };
                };
            };
        };
        /** @description The redirect of EXT:redirects for the path. */
        HeadlessPagesRedirect: {
            /**
             * Format: uri
             * @description Absolute URL of the redirect target.
             */
            url: string;
            /** @description HTTP status code of the redirect, e.g. 301. */
            statusCode: number;
        };
        /** @description A content type the site allows without its columns. */
        HeadlessContentFallbackRead: {
            uid: number;
            /** @enum {string} */
            CType: "menu_subpages";
            header: string;
            previewState?: components["schemas"]["PreviewState"];
        };
        HeadlessSitemapRead: components["schemas"]["HeadlessSitemapIndex"] | components["schemas"]["HeadlessSitemapUrls"];
        HeadlessSitemapIndex: {
            /** @description Every page of every sitemap with URLs. */
            sitemaps: components["schemas"]["HeadlessSitemapIndexEntry"][];
        };
        HeadlessSitemapIndexEntry: {
            /**
             * @description Name of the sitemap: "pages" or a record sitemap.
             * @enum {string}
             */
            sitemap: "pages" | "events";
            page: number;
            /**
             * Format: date-time
             * @description Last modification of any URL of the sitemap (ISO 8601); null when unknown.
             */
            lastModified: string | null;
        };
        HeadlessSitemapUrls: {
            /**
             * @description Name of the sitemap: "pages" or a record sitemap.
             * @enum {string}
             */
            sitemap: "pages" | "events";
            page: number;
            totalPages: number;
            urls: components["schemas"]["HeadlessSitemapUrl"][];
        };
        HeadlessSitemapUrl: {
            /**
             * Format: uri
             * @description Absolute URL on the frontend base.
             */
            loc: string;
            /**
             * Format: date-time
             * @description Last modification (ISO 8601); null when unknown.
             */
            lastModified: string | null;
            /**
             * @description Change frequency of a page; null when unset and for records.
             * @enum {string|null}
             */
            changefreq: "always" | "hourly" | "daily" | "weekly" | "monthly" | "yearly" | "never" | null;
            /** @description Priority of a page; 0.5 for records. */
            priority: number;
        };
    };
    responses: never;
    parameters: never;
    requestBodies: never;
    headers: never;
    pathItems: never;
}
export type $defs = Record<string, never>;
export interface operations {
    listHeadless_bootstrap: {
        parameters: {
            query?: never;
            header?: {
                /** @description Preview: also return hidden and scheduled records and the versions of the backend user's workspace, each with its previewState. Needs a backend user who may read the records in the backend; an API key also needs the scope "headless_bootstrap:preview". Anyone else gets 403. Preview responses are never cached. */
                "X-TCA-API-Preview"?: "1" | "true";
            };
            path?: never;
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description The site data */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HeadlessBootstrapRead"];
                };
            };
            /** @description Forbidden */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    listHeadless_llms: {
        parameters: {
            query?: {
                /** @description Every page with its Markdown; needs headless_markdown and headless_pages. */
                full?: "1";
            };
            header?: never;
            path?: never;
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description The llms.txt of the site */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "text/markdown": string;
                };
            };
            /** @description "full" is not "1" */
            400: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description With full=1: the request may not read headless_markdown or headless_pages */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description With full=1: the site does not serve headless_markdown or headless_pages */
            404: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Internal server error */
            500: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    listHeadless_markdown: {
        parameters: {
            query: {
                /** @description Page path below the base of the request language, e.g. "/about". */
                path: string;
            };
            header?: {
                /** @description Preview: also return hidden and scheduled records and the versions of the backend user's workspace, each with its previewState. Needs a backend user who may read the records in the backend; an API key also needs the scope "headless_markdown:preview". Anyone else gets 403. Preview responses are never cached. */
                "X-TCA-API-Preview"?: "1" | "true";
            };
            path?: never;
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description The page as Markdown */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "text/markdown": string;
                };
            };
            /** @description The path is missing */
            400: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Forbidden */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description The page is not found or not served in the request language */
            404: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Internal server error */
            500: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    showHeadless_markdown: {
        parameters: {
            query?: never;
            header?: {
                /** @description Preview: also return hidden and scheduled records and the versions of the backend user's workspace, each with its previewState. Needs a backend user who may read the records in the backend; an API key also needs the scope "headless_markdown:preview". Anyone else gets 403. Preview responses are never cached. */
                "X-TCA-API-Preview"?: "1" | "true";
            };
            path: {
                uid: number;
            };
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description The page as Markdown */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "text/markdown": string;
                };
            };
            /** @description Forbidden */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description The page is not found or not served in the request language */
            404: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Internal server error */
            500: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    showHeadless_navigation: {
        parameters: {
            query?: {
                /** @description Sparse fieldset: only return the specified columns and virtual properties (plus @type, @id, uid) */
                "fields[]"?: string[];
                /** @description Number of page levels below the page. Defaults to the site setting tca_api_headless.navigation.depth; values above tca_api_headless.navigation.maxDepth are capped. */
                depth?: number;
                /** @description uid of the page the visitor is on: sets "current" and "active" of the entries. A page this endpoint does not deliver (another site, not visible, not available in the request language) is ignored. */
                current?: number;
            };
            header?: {
                /** @description Preview: also return hidden and scheduled records and the versions of the backend user's workspace, each with its previewState. Needs a backend user who may read the records in the backend; an API key also needs the scope "headless_navigation:preview". Anyone else gets 403. Preview responses are never cached. */
                "X-TCA-API-Preview"?: "1" | "true";
            };
            path: {
                uid: number;
            };
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description Successful response */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HeadlessNavigationRead"];
                };
            };
            /** @description The depth or the current page is not a positive integer */
            400: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Forbidden */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Not found */
            404: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Internal server error */
            500: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    listHeadless_pages: {
        parameters: {
            query: {
                /** @description Page path below the base of the request language, e.g. "/about". */
                path: string;
            };
            header?: {
                /** @description Preview: also return hidden and scheduled records and the versions of the backend user's workspace, each with its previewState. Needs a backend user who may read the records in the backend; an API key also needs the scope "headless_pages:preview". Anyone else gets 403. Preview responses are never cached. */
                "X-TCA-API-Preview"?: "1" | "true";
            };
            path?: never;
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description Successful response */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HeadlessPagesCollection"];
                };
            };
            /** @description The path is missing */
            400: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Forbidden */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Internal server error */
            500: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    showHeadless_pages: {
        parameters: {
            query?: {
                /** @description Sparse fieldset: only return the specified columns and virtual properties (plus @type, @id, uid) */
                "fields[]"?: string[];
            };
            header?: {
                /** @description Preview: also return hidden and scheduled records and the versions of the backend user's workspace, each with its previewState. Needs a backend user who may read the records in the backend; an API key also needs the scope "headless_pages:preview". Anyone else gets 403. Preview responses are never cached. */
                "X-TCA-API-Preview"?: "1" | "true";
            };
            path: {
                uid: number;
            };
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description Successful response */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HeadlessPagesRead"];
                };
            };
            /** @description Forbidden */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description The page is not found, with the error page of the site */
            404: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HeadlessPagesNotFound"];
                };
            };
            /** @description Internal server error */
            500: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    listHeadless_sitemap: {
        parameters: {
            query?: {
                /** @description A sitemap; without it, the index. */
                sitemap?: "pages" | "events";
                /** @description Page of the sitemap; only with "sitemap". */
                page?: number;
                /** @description Sitemap XML instead of JSON. */
                format?: "xml";
            };
            header?: never;
            path?: never;
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description The index or the page of the sitemap */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HeadlessSitemapRead"];
                    "application/xml": string;
                };
            };
            /** @description A parameter is invalid */
            400: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description The site has no such sitemap or page of it */
            404: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    listCalendar_events: {
        parameters: {
            query?: {
                page?: number;
                itemsPerPage?: number;
                /** @description Filter by starts_at (RangeFilter). Supply one or more bounds as starts_at[gte]=…, [lte], [gt] or [lt]. */
                starts_at?: {
                    gte?: string;
                    lte?: string;
                    gt?: string;
                    lt?: string;
                };
                /** @description Filter by categories (MmFilter). Supply one or more values as categories[]. */
                "categories[]"?: string[];
                /** @description Sparse fieldset: only return the specified columns and virtual properties (plus @type, @id, uid) */
                "fields[]"?: string[];
            };
            header?: {
                /** @description Preview: also return hidden and scheduled records and the versions of the backend user's workspace, each with its previewState. Needs a backend user who may read the records in the backend; an API key also needs the scope "calendar_events:preview". Anyone else gets 403. Preview responses are never cached. */
                "X-TCA-API-Preview"?: "1" | "true";
            };
            path?: never;
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description Successful response */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["CalendarEventCollection"];
                };
            };
            /** @description Bad request */
            400: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Forbidden */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Internal server error */
            500: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
    showCalendar_events: {
        parameters: {
            query?: {
                /** @description Sparse fieldset: only return the specified columns and virtual properties (plus @type, @id, uid) */
                "fields[]"?: string[];
            };
            header?: {
                /** @description Preview: also return hidden and scheduled records and the versions of the backend user's workspace, each with its previewState. Needs a backend user who may read the records in the backend; an API key also needs the scope "calendar_events:preview". Anyone else gets 403. Preview responses are never cached. */
                "X-TCA-API-Preview"?: "1" | "true";
            };
            path: {
                uid: number;
            };
            cookie?: never;
        };
        requestBody?: never;
        responses: {
            /** @description Successful response */
            200: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["CalendarEventRead"];
                };
            };
            /** @description Forbidden */
            403: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Not found */
            404: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
            /** @description Internal server error */
            500: {
                headers: {
                    [name: string]: unknown;
                };
                content: {
                    "application/ld+json": components["schemas"]["HydraError"];
                };
            };
        };
    };
}
