jQuery( function ( $ ) {
    // The order of the hidden field_order[] inputs is what gets saved
    $( '.viloki-compare-sortable' ).sortable( {
        axis: 'y',
        cancel: 'input, .viloki-compare-toggle',
        containment: 'parent',
        tolerance: 'pointer',
    } );

    $( '.viloki-compare-reset' ).on( 'click', function () {
        return window.confirm( $( this ).data( 'confirm' ) );
    } );
} );
