(function (blocks, element, components, blockEditor, i18n) {
    'use strict';
    var el = element.createElement;
    var InspectorControls = blockEditor.InspectorControls;
    var PanelBody = components.PanelBody;
    var TextControl = components.TextControl;
    var RangeControl = components.RangeControl;
    var SelectControl = components.SelectControl;
    var ToggleControl = components.ToggleControl;
    var Placeholder = components.Placeholder;
    var __ = i18n.__;

    blocks.registerBlockType('tomevexa-book-catalog/catalogo', {
        apiVersion: 2,
        title: __('Catalogo Tomevexa Book Catalog', 'tomevexa-book-catalog'),
        icon: 'book-alt',
        category: 'widgets',
        attributes: { fields:{type:'string'}, perPage:{type:'number'}, layout:{type:'string'}, columns:{type:'number'}, ajax:{type:'boolean'} },
        edit: function (props) {
            var a=props.attributes, set=props.setAttributes;
            return [el(InspectorControls, {}, el(PanelBody,{title:__('Impostazioni catalogo','tomevexa-book-catalog')},
                el(TextControl,{label:__('Campi di ricerca','tomevexa-book-catalog'),value:a.fields||'',onChange:function(v){set({fields:v});}}),
                el(RangeControl,{label:__('Libri per pagina','tomevexa-book-catalog'),value:a.perPage||12,min:1,max:50,onChange:function(v){set({perPage:v});}}),
                el(SelectControl,{label:__('Layout','tomevexa-book-catalog'),value:a.layout||'grid',options:[{label:__('Griglia','tomevexa-book-catalog'),value:'grid'},{label:__('Lista','tomevexa-book-catalog'),value:'list'}],onChange:function(v){set({layout:v});}}),
                el(RangeControl,{label:__('Colonne','tomevexa-book-catalog'),value:a.columns||4,min:2,max:6,onChange:function(v){set({columns:v});}}),
                el(ToggleControl,{label:__('AJAX','tomevexa-book-catalog'),checked:a.ajax!==false,onChange:function(v){set({ajax:v});}})
            )), el(Placeholder,{icon:'book-alt',label:__('Catalogo Tomevexa Book Catalog','tomevexa-book-catalog')},__('Il catalogo dinamico sarà visualizzato nel sito. Configuralo dalla barra laterale.','tomevexa-book-catalog'))];
        },
        save: function(){return null;}
    });

    blocks.registerBlockType('tomevexa-book-catalog/libro', {
        apiVersion: 2,
        title: __('Libro Tomevexa Book Catalog', 'tomevexa-book-catalog'),
        icon: 'book',
        category: 'widgets',
        attributes: { bookId:{type:'number'}, isbn:{type:'string'} },
        edit: function(props){var a=props.attributes,set=props.setAttributes;return el(Placeholder,{icon:'book',label:__('Libro Tomevexa Book Catalog','tomevexa-book-catalog')},
            el(TextControl,{label:__('ID libro','tomevexa-book-catalog'),type:'number',value:a.bookId||'',onChange:function(v){set({bookId:parseInt(v,10)||0});}}),
            el(TextControl,{label:__('ISBN alternativo','tomevexa-book-catalog'),value:a.isbn||'',onChange:function(v){set({isbn:v});}}));},
        save:function(){return null;}
    });
})(window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor, window.wp.i18n);
