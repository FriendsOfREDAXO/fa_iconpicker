/**
 * FA picker
 */
class FAPicker {
    config = null;
    target = null;
    widget = null;
    details = null;

    // const
    iconLength = 38; // px
    scrollbarSpace = 10; // px
    fadeInSpeed = 300; // ms
    iconTooltipDelay = 1000; // ms
    iconTooltipTimeout = null;
    searchKeyUpDelay = 500; // ms
    searchTimeout = null;
    scrollPagingDelay = 200; // ms
    scrollPagingTimeout = null;
    latestUsedCookieName = 'rex-fa-iconpicker-latest-v2';

    tooltipSettings = {
        delay: {
            show: 500,
            hide: 0
        }
    };

    // current settings
    maxPages = 0;
    activeIcons = {};
    styles = [];          // available family/style combinations [{key, family, style, familyLabel, styleLabel, short, classes}]
    families = [];        // available families [{family, label}]
    classTokens = [];     // all class tokens of styles (to strip from target values)
    stylesLoaded = false;
    iconRequest = null;
    scrollPagingLastPos = 0;

    /**
     * init / constructor
     * @param target DOM Object
     * @param config user settings
     */
    constructor(target, config = {}) {
        // check if already initialized
        if(typeof(target.FAPicker) != "undefined") {
            return;
        }

        // create reference to get picker from input
        this.target = $(target);
        this.target.attr('autocomplete', 'off');

        target.FAPicker = this;

        // set picker config and apply custom attribute settings
        this.applyConfig(config);

        if(this.config['clear-target']) {
            this.target.prop("readonly", true);
        }

        // create widget
        this.initWidget();

        // put initial values into internal icon stack
        this.syncIconSelection();
    }

    /**
     * notify about changed target value with native events
     * (jQuery .trigger() does not reach listeners added via addEventListener, e.g. Alpine.js x-model in MForm repeaters / Vue / React)
     */
    notifyChange() {
        const target = this.target[0];

        target.dispatchEvent(new Event('input', {bubbles: true}));
        target.dispatchEvent(new Event('change', {bubbles: true}));
    }

    /**
     * remove widget and references (target removed from dom)
     */
    destroy() {
        this.clearDetails();

        if(this.widget) {
            this.widget.remove();
        }

        if(this.target && this.target[0]) {
            delete this.target[0].FAPicker;
        }
    }

    /**
     * init pickers for all matching fields inside given element (or the element itself)
     */
    static initWithin(element) {
        const selector = 'input.rex-fa-iconpicker[type=text], input.rex-fa-iconpicker:not([type]), textarea.rex-fa-iconpicker';
        const fields = [];

        if(element.matches && element.matches(selector)) {
            fields.push(element);
        }

        if(element.querySelectorAll) {
            fields.push(...element.querySelectorAll(selector));
        }

        fields.forEach((field) => {
            // skip fields inside <template> (alpine/vue templates are cloned later) and already initialized fields
            if(field.closest('template') || typeof(field.FAPicker) != "undefined") {
                return;
            }

            new FAPicker(field);
        });
    }

    /**
     * escape string for html output
     */
    static escape(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    /**
     * map settings of addon versions < 2.0 (weights T/L/R/S/D/B) to families/styles
     */
    static mapLegacyConfig(config) {
        const styleMap = {T: 'thin', L: 'light', R: 'regular', S: 'solid'};
        const previewMap = {
            T: ['classic', 'thin'], L: ['classic', 'light'], R: ['classic', 'regular'],
            S: ['classic', 'solid'], D: ['duotone', 'solid'], B: ['brands', 'brands']
        };

        if(config['weights'] !== undefined) {
            let weights = String(config['weights']).toUpperCase();
            let families = {}, styles = {};

            for(const weight of weights) {
                if(styleMap[weight]) {
                    families['classic'] = true;
                    styles[styleMap[weight]] = true;
                } else if(weight == 'D') {
                    families['duotone'] = true;
                    styles['solid'] = true;
                } else if(weight == 'B') {
                    families['brands'] = true;
                }
            }

            if(weights.length < 6) {
                config['families'] = Object.keys(families).join(',') || '*';
                config['styles'] = Object.keys(styles).join(',') || '*';
            }

            delete config['weights'];
        }

        if(config['preview-weight'] !== undefined) {
            let preview = previewMap[String(config['preview-weight']).toUpperCase()];

            if(preview) {
                config['preview-family'] = preview[0];
                config['preview-style'] = preview[1];
            }

            delete config['preview-weight'];
        }

        if(config['add-weight'] !== undefined) {
            config['add-style'] = config['add-weight'];
            delete config['add-weight'];
        }

        if(config['weight-selector'] !== undefined) {
            config['style-selector'] = config['weight-selector'];
            delete config['weight-selector'];
        }

        return config;
    }

    /**
     * set configs
     * @param config user settings
     */
    applyConfig(config = {}) {
        let currentSettings = Object.assign({}, FAPickerSettings);
        let attributeSettings = {};

        // legacy attributes
        ['weights', 'preview-weight', 'add-weight', 'weight-selector'].forEach((key) => {
            let value = this.target.attr('data-fa-' + key);

            if(value !== undefined) {
                attributeSettings[key] = (key == 'add-weight' || key == 'weight-selector' ? parseInt(value) == 1 : value);
            }
        });

        attributeSettings = FAPicker.mapLegacyConfig(attributeSettings);

        for (const [key, value] of Object.entries(currentSettings)) {
            let attr = this.target.attr('data-fa-'+ key);

            if(attr == undefined) {
                continue;
            }

            switch(typeof(value)) {
                case 'boolean':
                    attributeSettings[key] = (parseInt(attr) == 1);
                    break;

                case 'number':
                    attributeSettings[key] = parseInt(attr);
                    break;

                default:
                    attributeSettings[key] = attr;
                    break;
            }
        }

        // apply attribute and user settings
        this.config = Object.assign(currentSettings, attributeSettings, FAPicker.mapLegacyConfig(Object.assign({}, config)));
    }

    /**
     * request data
     */
    requestData(data = {}) {
        const urlParams = new URLSearchParams(window.location.search);

        return Object.assign({
            "page": urlParams.get('page'),
            "rex-api-call": "fa_iconpicker",
            "families": this.config['families'],
            "styles": this.config['styles'],
            "icons": this.config['icons']
        }, data);
    }

    /**
     * init overlay
     */
    initWidget() {
        const _self = this;
        const scope = FAPickerPackage.scopeClass || 'rex-fa-scope';

        this.widget = $(
            '<div class="fa-iconpicker-widget hidden">' +
                '<div class="fa-iconpicker-inner">'+
                    '<div class="fa-iconpicker-search hidden"><input type="text" placeholder="'+ FAPicker.escape(FAPickerAddonI18N['fa_iconpicker_widget_search_placeholder']) +'"></div>' +
                    '<div class="fa-iconpicker-family hidden"><select></select></div>' +
                    '<div class="fa-iconpicker-latest hidden">' +
                        '<label>'+ FAPickerAddonI18N['fa_iconpicker_widget_label_last_used'] +'</label>' +
                        '<div class="fa-iconpicker-latest-wrapper '+ scope +'"></div>' +
                    '</div>' +
                    '<div class="fa-iconpicker-icons">' +
                        '<label>'+ FAPickerAddonI18N['fa_iconpicker_widget_label_icons'] +' <span class="fa-iconpicker-icons-count"></span></label>' +
                        '<div class="fa-iconpicker-icons-wrapper '+ scope +'">' +
                            '<div class="fa-iconpicker-pager"></div>' +
                            '<div class="fa-iconpicker-no-icons hidden">'+ FAPickerAddonI18N['fa_iconpicker_widget_no_icons'] +'</div>' +
                        '</div>' +
                    '</div>' +
                '</div>'+
                '<div class="fa-iconpicker-package-info">'+ FAPicker.escape(FAPickerPackage.version) +' '+ FAPicker.escape(FAPickerPackage.variant) +'<span class="hidden">'+ FAPickerAddonI18N['fa_iconpicker_packages_subset'] +'</span></div>' +
                '<div class="fa-iconpicker-close hidden"><button type="button" data-toggle="tooltip" data-placement="right" title="'+ FAPicker.escape(FAPickerAddonI18N['fa_iconpicker_widget_close_tooltip']) +'"><i class="rex-icon fa-times"></i></button></div>' +
                '<div class="fa-iconpicker-move hidden"><button type="button"><i class="rex-icon fa-arrows-alt"></i></button></div>' +
                '<div class="fa-iconpicker-clear hidden"><button type="button" data-toggle="tooltip" data-placement="right" title="'+ FAPicker.escape(FAPickerAddonI18N['fa_iconpicker_widget_clear_tooltip']) +'"><i class="rex-icon fa-ban"></i></button></div>' +
                '<div class="fa-iconpicker-styles hidden"></div>' +
            '</div>');

        this.widget.appendTo("body");

        // subset?
        if(FAPickerPackage.subset != null) {
            this.widget.find(".fa-iconpicker-package-info span").removeClass("hidden");
        }

        // add custom class
        if($.trim(this.config.class) != "") {
            this.widget.addClass(this.config.class);
        }

        // set dimensions
        let width = ((this.config.columns * this.iconLength) + this.scrollbarSpace) +'px';
        this.widget.find(".fa-iconpicker-icons .fa-iconpicker-icons-wrapper").css('width', width);
        this.widget.find(".fa-iconpicker-icons .fa-iconpicker-icons-wrapper").css('height', (this.config.rows * this.iconLength) +'px');
        this.widget.find(".fa-iconpicker-family").css('width', width);

        // handle search
        if(!this.config['hide-search']) {
            this.widget.addClass("with-search");
            this.widget.find(".fa-iconpicker-search").removeClass("hidden");
            this.initSearch();
        }

        // handle latest used
        if(!this.config['hide-latest-used']) {
            this.widget.addClass("with-latest-used");
            this.widget.find(".fa-iconpicker-latest").css('width', width);
            this.widget.find(".fa-iconpicker-latest").removeClass("hidden");

            this.widget.find(".fa-iconpicker-latest").scroll(function(){
                _self.clearDetails();
            });
        }

        // handle close button
        if(this.config['close-with-button']) {
            this.widget.addClass("with-close-button");
            this.widget.find(".fa-iconpicker-close").removeClass("hidden").children("button").click(function() {
                _self.hideWidget();
            });
        } else {
            $(document).click((event) => {
                // target removed from dom while handling the click (e.g. re-rendered style buttons) -> not an outside click
                if (!document.documentElement.contains(event.target)) {
                    return;
                }

                if (!$(event.target).closest(_self.widget).length &&
                    !$(event.target).closest(_self.target).length &&
                    !$(event.target).closest(_self.details).length &&
                    !_self.widget.hasClass("hidden")
                ) {
                    _self.hideWidget();
                }
            });
        }

        // handle move (dnd) button
        if(this.config['movable']) {
            this.widget.addClass("with-move-button");

            let dragButton = this.widget.find(".fa-iconpicker-move");

            dragButton.mousedown(startDragPicker);

            function startDragPicker(e) {
                document.onmouseup = stopDragPicker;
                document.onmousemove = dragPicker;

                _self.widget.data("drag-start-offset-x", e.clientX - _self.widget.offset().left);
                _self.widget.data("drag-start-offset-y", e.clientY + $("html").scrollTop() - _self.widget.offset().top);
                _self.widget.addClass("moving");
            }

            function dragPicker(e) {
                e = e || window.event;
                e.preventDefault();

                // set the picker's new position
                _self.widget.css("left", (e.clientX - _self.widget.data("drag-start-offset-x")) + "px");
                _self.widget.css("top", (e.clientY - _self.widget.data("drag-start-offset-y")) + "px");
            }

            // stop moving when mouse button is released:
            function stopDragPicker() {
                document.onmouseup = null;
                document.onmousemove = null;

                _self.widget.addClass("moved");
                _self.widget.removeClass("moving");
            }

            this.widget.find(".fa-iconpicker-move").removeClass("hidden").children("button").dblclick(function() {
                _self.widget.removeClass("moved moving");
                _self.setPickerPosition();
            });
        }

        // handle clear button
        if(this.config['clear-target']) {
            this.widget.addClass("with-clear-button");

            this.widget.find(".fa-iconpicker-clear").removeClass("hidden").children("button").click(function() {
                _self.target.val(""); _self.notifyChange();
                _self.activeIcons = {};

                // remove active class from all buttons
                _self.widget.find(".fa-iconpicker-pager .fa-iconpicker-page button").removeClass("active");
                _self.widget.find(".fa-iconpicker-latest-wrapper button").removeClass("active");

                $(_self.details).find("button").removeClass("active");
            });
        }

        // family selector
        this.widget.find(".fa-iconpicker-family select").on("change", function() {
            let family = $(this).val();
            let styles = _self.getStylesOfFamily(family);
            let style = styles.find((s) => s.style == _self.config['preview-style']) || styles.find((s) => s.style == 'regular') || styles[0];

            if(style) {
                _self.setPreviewStyle(style.family, style.style);
            }
        });

        // handle paging by scrolling
        this.initPaging();

        // bind events to target
        this.target.bind("focusin", function(){
            _self.showWidget();
        });

        // enable delayed tooltips for picker tools
        this.widget.find('[data-toggle="tooltip"]').tooltip(this.tooltipSettings);

        // on document scroll move active picker
        $(document).scroll(function() {
            if(!_self.widget.hasClass("hidden")) {
                _self.setPickerPosition();
            }

            $(_self.details).remove();
        });

        // load available styles, then icons
        this.loadStyles();
    }

    /**
     * clear icon details overlay
     */
    clearDetails() {
        if(this.iconTooltipTimeout != null) {
            clearTimeout(this.iconTooltipTimeout);
            this.iconTooltipTimeout = null;
        }

        $(this.details).remove();
    }

    /**
     * call event handler (function or name of global function)
     */
    callHandler(name, ...args) {
        let handler = this.config[name];

        if(typeof(handler) == "function") {
            return handler(...args);
        } else if(typeof(handler) == "string" && handler != "" && typeof(window[handler]) == "function") {
            return window[handler](...args);
        }

        return true;
    }

    /**
     * show picker widget
     */
    showWidget() {
        const _self = this;

        if(this.callHandler('onbeforeshow', this.target[0]) === false) {
            return;
        }

        if(this.widget.hasClass("hidden")) {
            this.widget.removeClass("hidden");
            this.widget.css("opacity", 0);
            this.setPickerPosition();

            this.widget.animate({
                opacity: 1
            }, this.fadeInSpeed, function() {
                _self.callHandler('onshow', _self.target[0]);
            });
        } else {
            this.setPickerPosition();
        }
    }

    /**
     * hide picker widget
     */
    hideWidget() {
        if(this.callHandler('onbeforehide', this.target[0]) === false) {
            return;
        }

        this.widget.addClass("hidden");
        this.clearDetails();
        this.callHandler('onhide', this.target[0]);
    }

    /**
     * calculate position below/above target
     */
    setPickerPosition() {
        // prevent action when manually moved
        if(this.widget.hasClass("moved")) {
            return;
        }

        let targetPosition = this.target.offset();
        let top = targetPosition.top + this.target.outerHeight() + 5 - $("html").scrollTop();

        if((top + this.widget.height()) > $(window).height()) {
            top = targetPosition.top - this.widget.height() - 7 - $("html").scrollTop();
        }

        this.widget.css("left", targetPosition.left + "px");
        this.widget.css("top", top + "px");
    }

    /**
     * styles of a family
     */
    getStylesOfFamily(family) {
        return this.styles.filter((s) => s.family == family);
    }

    /**
     * style object by family and style
     */
    getStyle(family, style) {
        return this.styles.find((s) => s.family == family && s.style == style) || null;
    }

    /**
     * classes of current preview style
     */
    getPreviewClasses() {
        let style = this.getStyle(this.config['preview-family'], this.config['preview-style']);
        return style ? style.classes : '';
    }

    /**
     * load available family/style combinations of active package
     */
    loadStyles() {
        const _self = this;

        $.ajax({
            url: 'index.php',
            type: 'POST',
            cache: false,
            dataType: 'json',
            data: this.requestData({"method": "get-styles"}),

            success: function(data) {
                _self.styles = data.styles || [];
                _self.families = data.families || [];
                _self.classTokens = data.classTokens || [];
                _self.stylesLoaded = true;

                // check preview style, fallback to first available
                if(!_self.getStyle(_self.config['preview-family'], _self.config['preview-style'])) {
                    let styles = _self.getStylesOfFamily(_self.config['preview-family']);
                    let fallback = styles.find((s) => s.style == _self.config['preview-style']) ||
                                   _self.styles.find((s) => s.style == _self.config['preview-style']) ||
                                   _self.styles.find((s) => s.family == 'classic' && s.style == 'regular') ||
                                   styles[0] || _self.styles[0];

                    if(fallback) {
                        _self.config['preview-family'] = fallback.family;
                        _self.config['preview-style'] = fallback.style;
                    }
                }

                _self.renderStyleSelector();
                _self.loadIcons();
                _self.updateLatestUsed();
            }
        });
    }

    /**
     * render family select and style buttons
     */
    renderStyleSelector() {
        const _self = this;
        let familyWrapper = this.widget.find(".fa-iconpicker-family");
        let familySelect = familyWrapper.children("select");
        let styleSelector = this.widget.children(".fa-iconpicker-styles");

        familySelect.empty();
        styleSelector.empty();

        if(!this.config['style-selector']) {
            familyWrapper.addClass("hidden");
            styleSelector.addClass("hidden");
            return;
        }

        // families
        this.families.forEach((family) => {
            $('<option>').val(family.family).text(family.label).appendTo(familySelect);
        });

        familySelect.val(this.config['preview-family']);
        familyWrapper.toggleClass("hidden", this.families.length < 2);
        this.widget.toggleClass("with-family-selector", this.families.length > 1);

        // styles of current family
        let styles = this.getStylesOfFamily(this.config['preview-family']);

        styles.forEach((style) => {
            $('<button type="button" value="'+ FAPicker.escape(style.style) +'" '+
                (this.config['preview-style'] == style.style ? 'class="active" ' : '') +
                'data-toggle="tooltip" data-placement="left" title="'+ FAPicker.escape(style.familyLabel + ' ' + style.styleLabel) +'">'+
                FAPicker.escape(style.short) +
              '</button>')
                .appendTo(styleSelector)
                .click(function() {
                    _self.setPreviewStyle(_self.config['preview-family'], $(this).val());
                });
        });

        styleSelector.toggleClass("hidden", styles.length < 2);
        styleSelector.find('[data-toggle="tooltip"]').tooltip(this.tooltipSettings);
    }

    /**
     * set preview family/style
     */
    setPreviewStyle(family, style) {
        if(family == this.config['preview-family'] && style == this.config['preview-style']) {
            return;
        }

        if(!this.getStyle(family, style)) {
            return;
        }

        let familyChanged = (family != this.config['preview-family']);

        this.config['preview-family'] = family;
        this.config['preview-style'] = style;

        // same family: only switch active button (keeps clicked button in dom), otherwise render styles of new family
        if(familyChanged) {
            this.widget.find(".fa-iconpicker-styles .tooltip").remove();
            this.renderStyleSelector();
        } else {
            this.widget.find(".fa-iconpicker-styles > button").each(function() {
                $(this).toggleClass("active", $(this).val() == style);
            });
        }
        this.loadIcons();

        if(this.config['add-style'] && this.config['insert-value'] == 'name' && Object.keys(this.activeIcons).length > 0) {
            this.updateTargetValue();
        }
    }

    /**
     * load page(s) with icons
     * @param page(int or null)
     */
    loadIcons(page = null) {
        const _self = this;

        if(!this.stylesLoaded) {
            return;
        }

        let pager = _self.widget.find(".fa-iconpicker-pager");
        let noIcons = _self.widget.find(".fa-iconpicker-no-icons");

        // cancel pending request
        if(_self.iconRequest && _self.iconRequest.readyState != 4) {
            _self.iconRequest.abort();
            _self.widget.find(".fa-iconpicker-pager .fa-iconpicker-page.loading").removeClass("loading");
        }

        if(page == null) {
            _self.widget.addClass("loading");
            pager.html("");
        } else {
            // set target pages loading
            for(let i = (page - _self.config.offset) ; i <= (page + _self.config.offset) ; i++) {
                _self.widget.find(".fa-iconpicker-pager .fa-iconpicker-page[data-index="+ i +"]:not(.filled)").addClass("loading");
            }
        }

        let data = this.requestData({
            "icon-page": page,
            "icon-search": $.trim(_self.widget.find(".fa-iconpicker-search").children().val()),
            "preview-family": this.config['preview-family'],
            "preview-style": this.config['preview-style'],
            "rows": this.config['rows'],
            "columns": this.config['columns'],
            "offset": this.config['offset'],
            "sort-by": this.config['sort-by'],
            "sort-direction": this.config['sort-direction']
        });

        _self.iconRequest = $.ajax({
            url: 'index.php',
            type: 'POST',
            async: true,
            cache: false,
            dataType: 'JSON',
            data: data,

            success: function(data) {
                let iconsPerPage = _self.config.rows * _self.config.columns;
                let targetPageIndex = 0;

                // create pages
                if(page == null) {
                    _self.maxPages = Math.ceil(data.iconCount / iconsPerPage);

                    for(let i=0 ; i<_self.maxPages ; i++) {
                        $('<div class="fa-iconpicker-page" data-index="'+ i +'" data-page="'+ (i+1) + ' / ' + _self.maxPages +'" style="height: '+ (_self.config.rows * _self.iconLength) +'px;"></div>').appendTo(pager);
                    }
                } else {
                    targetPageIndex = page - _self.config.offset;

                    // unset target pages loading
                    for(let i = (page - _self.config.offset) ; i <= (page + _self.config.offset) ; i++) {
                        _self.widget.find(".fa-iconpicker-pager .fa-iconpicker-page[data-index="+ i +"]:not(.filled)").removeClass("loading");
                    }
                }

                // add icons to pages
                let targetPage = pager.children('[data-index='+ targetPageIndex +']');

                if(data.icons.length > 0) {
                    targetPage.addClass("filled");
                }

                noIcons.toggleClass("hidden", data.icons.length > 0);

                for(let i=0 ; i<data.icons.length ; i++) {
                    if(i > 0 && i % iconsPerPage == 0) {
                        targetPageIndex++;
                        targetPage = pager.children('[data-index='+ targetPageIndex +']');
                        targetPage.addClass("filled");
                    }

                    _self.createIconButton(data.icons[i], data.classes).appendTo(targetPage);
                }

                // bind events to buttons
                _self.bindIconButtons(pager.find("button:not(.initialized)"));

                // sync and update
                _self.syncIconSelection(function(){
                    _self.markActiveButtons();
                });

                // insert count
                _self.widget.find(".fa-iconpicker-icons-count").html(data.iconCount > 0 ? "(" + data.iconCount + ")" : "");

                // disable loading
                _self.widget.removeClass("loading");
            }
        });
    }

    /**
     * create icon button
     */
    createIconButton(icon, classes) {
        let searchTerms = [];

        try {
            searchTerms = JSON.parse(icon.searchterms || '[]') || [];
        } catch (e) {}

        return $('<button type="button" ' +
            'class="'+ FAPicker.escape(this.config['icon-class']) +'" ' +
            'data-id="'+ FAPicker.escape(icon.id) +'" ' +
            'data-name="'+ FAPicker.escape(icon.name) +'" ' +
            'data-code="'+ FAPicker.escape(icon.code) +'" ' +
            'data-label="'+ FAPicker.escape(icon.label) +'" ' +
            'data-svg-hash="'+ FAPicker.escape(icon['svg-hash']) +'" ' +
            'data-search-terms="'+ FAPicker.escape(searchTerms.join(", ")) +'" ' +
            'data-styles="'+ FAPicker.escape(icon.allstyles) +'" ' +
            'data-classes="'+ FAPicker.escape(classes) +'">' +
                '<i class="'+ FAPicker.escape(classes) +' fa-'+ FAPicker.escape(icon.name) +'"></i>' +
          '</button>');
    }

    /**
     * bind click/hover events to icon buttons
     */
    bindIconButtons(buttons) {
        const _self = this;

        buttons.click(function(e) {
            e.stopPropagation();

            if(_self.callHandler('onbeforeselect', this, _self.target[0]) === false) {
                return;
            }

            _self.selectIcon($(this));
        });

        if(_self.config['details-on-hover']) {
            buttons.mouseenter(function() {
                _self.showIconDetails($(this));
            });

            buttons.mouseleave(function(){
                if(_self.iconTooltipTimeout != null) {
                    clearTimeout(_self.iconTooltipTimeout);
                    _self.iconTooltipTimeout = null;
                }
            });
        }

        buttons.addClass("initialized");
    }

    /**
     * load icon svg
     * @param iconID
     */
    async loadSVG(iconID) {
        try {
            return await $.ajax({
                url: 'index.php',
                type: 'POST',
                async: true,
                cache: false,
                dataType: 'text',
                data: this.requestData({
                    "method": "get-icon-svg",
                    "icon-id": iconID
                })
            });
        } catch (error) {
            console.error(error);
        }
    }

    /**
     * init search
     */
    initSearch() {
        let search = this.widget.find(".fa-iconpicker-search:not(.hidden)").children();
        const _self = this;

        if(search.length == 0) {
            return;
        }

        search.keyup(function() {
            if (_self.searchTimeout != null) {
                clearTimeout(_self.searchTimeout);
                _self.searchTimeout = null;
            }

            _self.searchTimeout = setTimeout(function() {
                _self.loadIcons();
            }, _self.searchKeyUpDelay);
        });
    }

    /**
     * init paging by scroll pos
     */
    initPaging() {
        const _self = this;

        this.widget.find(".fa-iconpicker-icons-wrapper").scroll(function(){
            if(_self.scrollPagingTimeout != null) {
                clearTimeout(_self.scrollPagingTimeout);
                _self.scrollPagingTimeout = null;
            }

            _self.clearDetails();

            let pages = _self.widget.find(".fa-iconpicker-icons-wrapper .fa-iconpicker-pager .fa-iconpicker-page");
            let direction = (_self.scrollPagingLastPos < this.scrollTop ? 'down' : 'up');
            let scrollTop = _self.scrollPagingLastPos = this.scrollTop;

            _self.scrollPagingTimeout = setTimeout(function(){
                // detect closest page
                let pageFound = false;

                pages.each(function(){
                    if(pageFound !== false) {
                        return;
                    }

                    if((direction == 'down' && ($(this).position().top - scrollTop) > 0) ||
                       (direction == 'up' && ($(this).position().top - scrollTop + (_self.config.rows * _self.iconLength)) > 0) ||
                       (
                           ($(this).position().top - scrollTop + (_self.config.rows * _self.iconLength / 2)) >= 0 &&
                           ($(this).position().top - scrollTop + (_self.config.rows * _self.iconLength / 2)) <= (_self.config.rows * _self.iconLength)
                       ) /* fallback condition */
                    ) {
                        pageFound = ($(this).hasClass("filled") ? true : parseInt($(this).attr("data-index")));
                    }
                });

                if(pageFound !== false && pageFound !== true) {
                    _self.loadIcons(pageFound);
                }
            }, _self.scrollPagingDelay);
        });
    }

    /**
     * split target value into single values (style classes are stripped)
     */
    getTargetValues() {
        let value = $.trim(this.target.val());

        if(value == "") {
            return [];
        }

        if(this.config['insert-value'] == "svg") {
            return value.split("</svg>").map((v) => $.trim(v)).filter((v) => v != "").map((v) => v + '</svg>');
        }

        let tokens = this.classTokens.length ? this.classTokens : ['fa', 'fat', 'fal', 'far', 'fas', 'fad', 'fab'];

        return value.split(/\s+/).filter((v) => v != "" && (this.config['insert-value'] != 'name' || tokens.indexOf(v) === -1));
    }

    /**
     * (un)select icon
     * @param button
     */
    selectIcon(button) {
        if(button.hasClass("loading")) {
            return;
        }

        const _self = this;

        let isDelete = false;
        let name = button.attr("data-name");
        let iconValue = (_self.config['insert-value'] == "svg" ? button.attr("data-svg-hash") : button.attr("data-"+ this.config['insert-value']));

        new Promise((resolve) => {
            if(_self.config['insert-value'] != "svg" || _self.activeIcons[name] != undefined) {
                resolve();
                return;
            }

            button.addClass("loading");

            _self.loadSVG(button.attr("data-id")).then(function(svg) {
                iconValue = svg;
                button.removeClass("loading");
                resolve();
            });
        }).then(() => {
            // add icon data to target
            if(_self.activeIcons[name] == undefined) {
                if(!_self.config.multiple) {
                    _self.activeIcons = {};
                    _self.target.val("");
                }

                _self.activeIcons[name] = (_self.config['insert-value'] == "name" ? "fa-" : "") + iconValue;
            }
            // remove icon from selection (and from target value, otherwise it would be kept as "unsynced" value)
            else {
                let removed = _self.activeIcons[name];
                let delimiter = (_self.config['insert-value'] == 'svg' ? '' : ' ');

                _self.target.val(_self.getTargetValues().filter((v) => v != removed).join(delimiter));
                delete _self.activeIcons[name];
                isDelete = true;
            }

            _self.updateTargetValue(function() {
                _self.callHandler('onselect', name, isDelete, _self.target[0]);
                _self.updateLatestUsed(!isDelete ? button : null);
            });
        });
    }

    /**
     * sync current set of loaded icons with local stack
     * @param callback function
     */
    syncIconSelection(callback = function(){}) {
        const _self = this;

        let values = this.getTargetValues();
        let buttons = _self.widget.find(".fa-iconpicker-pager .fa-iconpicker-page button");
        let searchAttr = (_self.config['insert-value'] == "svg" ? 'svg-hash' : _self.config['insert-value']);
        let promises = [];

        values.forEach(function(iconValue) {
            if(_self.config['insert-value'] == "svg") {
                promises.push(_self.sha1(iconValue).then(function (sha1Value) {
                    let button = buttons.filter('[data-svg-hash="' + sha1Value + '"]');

                    if (button.length) {
                        _self.activeIcons[button.first().attr("data-name")] = iconValue;
                    }
                }));
            } else {
                let buttonValue = (_self.config['insert-value'] == 'name' ? iconValue.replace(/^fa-/, '') : iconValue);
                let button = buttons.filter(function() {
                    return $(this).attr('data-' + searchAttr) == buttonValue;
                });

                if (button.length) {
                    _self.activeIcons[button.first().attr("data-name")] = iconValue;
                }
            }
        });

        Promise.all(promises).then(() => callback());
    }

    async sha1(value) {
        const buffer = new TextEncoder('utf-8').encode(value);
        const digest = await crypto.subtle.digest('SHA-1', buffer);

        // Convert digest to hex string
        return Array.from(new Uint8Array(digest)).map(x => x.toString(16).padStart(2, '0')).join('');
    }

    /**
     * get unsynced icons (icons inserted in target input but button not (yet) visible)
     */
    async getUnsyncedIcons() {
        let active = Object.values(this.activeIcons);
        let activeNames = Object.keys(this.activeIcons);
        let result = [];

        for(const iconValue of this.getTargetValues()) {
            if(active.indexOf(iconValue) !== -1) {
                continue;
            }

            // name values without matching active icon (not loaded yet)
            if(this.config['insert-value'] == 'name' && activeNames.indexOf(iconValue.replace(/^fa-/, '')) !== -1) {
                continue;
            }

            result.push(iconValue);
        }

        return result;
    }

    /**
     * mark active buttons in pager, latest used and details
     */
    markActiveButtons() {
        const _self = this;
        let insertValue = this.config['insert-value'];
        let all = this.widget.find(".fa-iconpicker-pager button, .fa-iconpicker-latest-wrapper button").add($(this.details).find("button"));

        all.removeClass("active");

        Object.keys(this.activeIcons).forEach((name) => {
            all.filter(function() {
                return $(this).attr("data-name") == name;
            }).addClass("active");
        });
    }

    /**
     * update input/textarea
     * @param callback can be passed from "selectIcon" method to hook event handler after inserting new value
     */
    updateTargetValue(callback = function(){}) {
        const _self = this;
        let insertValue = this.config['insert-value'];
        let delimiter = (insertValue == 'svg' ? '' : ' ');

        this.getUnsyncedIcons().then(function(unsynced) {
            // single mode: selected icon replaces everything
            if(!_self.config.multiple) {
                unsynced = [];
            }

            let values = Object.values(_self.activeIcons).concat(unsynced);
            let value = $.trim(values.join(delimiter));

            // add style classes
            if(value != "" && _self.config['add-style'] && insertValue == 'name') {
                value = _self.getPreviewClasses() + " " + value;
            }

            _self.target.val(value);
            _self.notifyChange();
            _self.markActiveButtons();
            callback();
        });
    }

    /**
     * overlay on hover over icon button
     */
    showIconDetails(button) {
        const _self = this;

        this.clearDetails();

        this.iconTooltipTimeout = setTimeout(function(){
            let cloneButton = button.clone(false, false);
            let name = button.attr("data-name");
            let iconStyles = (button.attr("data-styles") || "").split(",").filter((s) => s != "");
            let styles = _self.styles.filter((s) => iconStyles.indexOf(s.key) !== -1);

            _self.details = $(
                '<div class="fa-iconpicker-icon-details '+ FAPicker.escape(FAPickerPackage.scopeClass || 'rex-fa-scope') +'">' +
                    '<div class="fa-iconpicker-icon-details-inner">' +
                        '<div class="fa-iconpicker-icon-details-name"><label>'+
                            FAPickerAddonI18N['fa_iconpicker_widget_icon_details_name'] +'</label><span>'+ FAPicker.escape(name) +'</span></div>' +
                        '<div class="fa-iconpicker-icon-details-search-code"><label>'+
                            FAPickerAddonI18N['fa_iconpicker_widget_icon_details_code'] +'</label><span>'+ FAPicker.escape(button.attr("data-code")) +'</span></div>' +
                        '<div class="fa-iconpicker-icon-details-search-label"><label>'+
                            FAPickerAddonI18N['fa_iconpicker_widget_icon_details_label'] +'</label><span>'+ FAPicker.escape(button.attr("data-label")) +'</span></div>' +
                        '<div class="fa-iconpicker-icon-details-search-terms '+ (button.attr("data-search-terms") == "" ? 'hidden' : '') +'"><label>'+
                            FAPickerAddonI18N['fa_iconpicker_widget_icon_details_searchterms'] +'</label><span>'+ FAPicker.escape(button.attr("data-search-terms")) +'</span></div>' +
                        '<div class="fa-iconpicker-icon-details-weights '+ (styles.length < 2 ? 'hidden' : '') +'"><label>'+
                            FAPickerAddonI18N['fa_iconpicker_widget_icon_details_weights'] +'</label><span></span></div>' +
                    '</div>' +
                '</div>');

            _self.details.appendTo($("body"));

            // show icon in all available (and allowed) styles, click switches preview style
            styles.forEach((style) => {
                $('<i class="'+ FAPicker.escape(style.classes) +' fa-'+ FAPicker.escape(name) +'" data-toggle="tooltip" data-placement="bottom" title="'+
                    FAPicker.escape(style.familyLabel + ' ' + style.styleLabel) +'"></i>')
                    .toggleClass("active", style.family == _self.config['preview-family'] && style.style == _self.config['preview-style'])
                    .appendTo(_self.details.find(".fa-iconpicker-icon-details-weights span"))
                    .click(function() {
                        _self.setPreviewStyle(style.family, style.style);
                        _self.clearDetails();
                    });
            });

            _self.details.find('[data-toggle="tooltip"]').tooltip(_self.tooltipSettings);

            _self.bindIconButtons(cloneButton.removeClass("initialized"));
            cloneButton.unbind("mouseenter mouseleave");
            cloneButton.appendTo(_self.details);

            _self.details.css("left", button.offset().left - 11 + "px");
            _self.details.css("top", (button.offset().top + button.outerHeight() + 2) + "px");
            _self.details.mouseleave(function(){
                $(this).remove();
            });

            _self.markActiveButtons();

            _self.details.animate({
                opacity: 1
            }, _self.fadeInSpeed);

        }, this.iconTooltipDelay);
    }

    /**
     * update latest used cookie & picker section
     * @param addedButton latest added icon button
     */
    updateLatestUsed(addedButton = null) {
        const _self = this;

        if(this.config['hide-latest-used']) {
            return;
        }

        let icons = [];

        try {
            let cookie = $.cookie(this.latestUsedCookieName);
            icons = (cookie == undefined ? [] : JSON.parse(cookie));
        } catch (e) {
            icons = [];
        }

        let latestUsed = this.widget.find(".fa-iconpicker-latest-wrapper");
        let limit = parseInt(this.config['latest-used-max']) || 10;

        latestUsed.html("");

        if(addedButton != null && addedButton.length) {
            let newIcon = {};

            ['id','name','code','label','svg-hash','search-terms','styles','classes'].forEach(value => {
                newIcon['data-'+ value] = addedButton.attr("data-"+ value);
            });

            // remove duplicates
            icons = icons.filter((value) => value['data-name'] != newIcon['data-name']);
            icons.push(newIcon);

            while(icons.length > limit) {
                icons.shift();
            }

            $.cookie(this.latestUsedCookieName, JSON.stringify(icons), { expires: 999, path: '/' });
        }

        // only icons, which exist in package (styles were loaded with package data)
        icons.slice().reverse().forEach(function(value) {
            let button = $('<button type="button" ' +
                'data-id="'+ FAPicker.escape(value['data-id']) +'" ' +
                'data-name="'+ FAPicker.escape(value['data-name']) +'" ' +
                'data-code="'+ FAPicker.escape(value['data-code']) +'" ' +
                'data-label="'+ FAPicker.escape(value['data-label']) +'" ' +
                'data-svg-hash="'+ FAPicker.escape(value['data-svg-hash']) +'" ' +
                'data-search-terms="'+ FAPicker.escape(value['data-search-terms']) +'" ' +
                'data-styles="'+ FAPicker.escape(value['data-styles']) +'" ' +
                'data-classes="'+ FAPicker.escape(value['data-classes']) +'">' +
                    '<i class="'+ FAPicker.escape(value['data-classes']) +' fa-'+ FAPicker.escape(value['data-name']) +'"></i>' +
                '</button>')
                .appendTo(latestUsed);

            _self.bindIconButtons(button);
        });

        this.markActiveButtons();
    }

    /**
     * get target input or textarea
     */
    get getTarget() {
        return this.target;
    }
}

/**
 * on load (including pjax)
 */
$(document).on('rex:ready', function (event, container) {
    FAPicker.initWithin(container && container[0] ? container[0] : document.body);
});

/**
 * fields added later (repeaters like MForm/Alpine.js, YForm be_manager_relation popups, mblock ...): init on insert,
 * remove widget when field is removed
 */
(function() {
    if(typeof(MutationObserver) == "undefined") {
        return;
    }

    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if(node.nodeType === 1) {
                    FAPicker.initWithin(node);
                }
            });

            mutation.removedNodes.forEach((node) => {
                if(node.nodeType !== 1) {
                    return;
                }

                const fields = (node.FAPicker ? [node] : []).concat(node.querySelectorAll ? [...node.querySelectorAll('.rex-fa-iconpicker')] : []);

                fields.forEach((field) => {
                    // only destroy if really removed (not just moved, e.g. sorting in repeater)
                    if(field.FAPicker && !document.documentElement.contains(field)) {
                        field.FAPicker.destroy();
                    }
                });
            });
        });
    });

    const start = () => observer.observe(document.body, {childList: true, subtree: true});

    if(document.body) {
        start();
    } else {
        document.addEventListener('DOMContentLoaded', start);
    }
})();

/*!
 * jQuery Cookie Plugin v1.3.1
 * https://github.com/carhartl/jquery-cookie
 *
 * Copyright 2013 Klaus Hartl
 * Released under the MIT license
 */
(function (factory) {
    if (typeof define === 'function' && define.amd) {
        // AMD. Register as anonymous module.
        define(['jquery'], factory);
    } else {
        // Browser globals.
        factory(jQuery);
    }
}(function ($) {

    var pluses = /\+/g;

    function raw(s) {
        return s;
    }

    function decoded(s) {
        return decodeURIComponent(s.replace(pluses, ' '));
    }

    function converted(s) {
        if (s.indexOf('"') === 0) {
            // This is a quoted cookie as according to RFC2068, unescape
            s = s.slice(1, -1).replace(/\\"/g, '"').replace(/\\\\/g, '\\');
        }
        try {
            return config.json ? JSON.parse(s) : s;
        } catch(er) {}
    }

    var config = $.cookie = function (key, value, options) {

        // write
        if (value !== undefined) {
            options = $.extend({}, config.defaults, options);

            if (typeof options.expires === 'number') {
                var days = options.expires, t = options.expires = new Date();
                t.setDate(t.getDate() + days);
            }

            value = config.json ? JSON.stringify(value) : String(value);

            return (document.cookie = [
                config.raw ? key : encodeURIComponent(key),
                '=',
                config.raw ? value : encodeURIComponent(value),
                options.expires ? '; expires=' + options.expires.toUTCString() : '', // use expires attribute, max-age is not supported by IE
                options.path    ? '; path=' + options.path : '',
                options.domain  ? '; domain=' + options.domain : '',
                options.secure  ? '; secure' : ''
            ].join(''));
        }

        // read
        var decode = config.raw ? raw : decoded;
        var cookies = document.cookie.split('; ');
        var result = key ? undefined : {};
        for (var i = 0, l = cookies.length; i < l; i++) {
            var parts = cookies[i].split('=');
            var name = decode(parts.shift());
            var cookie = decode(parts.join('='));

            if (key && key === name) {
                result = converted(cookie);
                break;
            }

            if (!key) {
                result[name] = converted(cookie);
            }
        }

        return result;
    };

    config.defaults = {};

    $.removeCookie = function (key, options) {
        if ($.cookie(key) !== undefined) {
            // Must not alter options, thus extending a fresh object...
            $.cookie(key, '', $.extend({}, options, { expires: -1 }));
            return true;
        }
        return false;
    };
}));
