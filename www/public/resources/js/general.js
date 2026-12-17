/**
 *  Event: redirect to the login page when an ajax request is refused because the session has expired
 */
$(document).ajaxError(function (event, jqXHR) {
    if (jqXHR.status === 401) {
        window.location.href = '/login';
    }
});

/**
 *  Event: open a slide panel
 */
$(document).on('click','.get-panel-btn',function () {
    mypanel.get($(this).attr('panel'));
});

/**
 *  Event: close a slide panel
 */
$(document).on('click','.slide-panel-close-btn',function () {
    mypanel.close($(this).attr('slide-panel'));
});

/**
 *  Event: hide slide panels and alerts on escape button press (tooltips are hidden by the Tooltip class)
 */
$(document).keyup(function (e) {
    if (e.key === "Escape") {
        mypanel.close();
        myalert.close();
    }
});

/**
 *  Event: print a copy icon on element with .copy class
 */
$(document).on('mouseenter','.copy',function () {
    // If the element is a <pre> tag, the copy icon is in the top right corner
    if ($(this).is('pre')) {
        $(this).append('<img src="/assets/icons/duplicate.svg" class="icon-lowopacity icon-copy-top-right margin-left-5" title="Copy to clipboard">');
    } else {
        $(this).append('<img src="/assets/icons/duplicate.svg" class="icon-lowopacity icon-copy margin-left-5" title="Copy to clipboard">');
    }
});

/**
 *  Event: remove copy icon on element with .copy class
 */
$(document).on('mouseleave','.copy',function () {
    $(this).find('.icon-copy').remove();
    $(this).find('.icon-copy-top-right').remove();
});

/**
 *  Event: copy parent text on click on element with .icon-copy class
 */
$(document).on('click','.icon-copy, .icon-copy-top-right',function (e) {
    // Prevent parent to be triggered
    e.stopPropagation();

    var text = $(this).parent().text().trim();

    navigator.clipboard.writeText(text).then(() => {
        myalert.print('Copied to clipboard', 'success');
    },() => {
        myalert.print('Failed to copy', 'error');
    });
});

/**
 *  Event: copy on click on element with .copy-input-onclick class
 */
$(document).on('click','.copy-input-onclick',function (e) {
    var text = $(this).val().trim();

    navigator.clipboard.writeText(text).then(() => {
        myalert.print('Copied to clipboard', 'success');
    },() => {
        myalert.print('Failed to copy', 'error');
    });
});

/**
 *  Event: click on a reloadable table page number
 */
$(document).on('click','.reloadable-table-page-btn',function () {
    /**
     *  Get table name and offset from parent
     */
    var table = $(this).parents('.reloadable-table').attr('table');
    var page = $(this).attr('page');

    /**
     *  Calculate offset from the number of items per page (10 by default)
     */
    var perPage = parseInt($(this).parents('.reloadable-table').attr('per-page')) || 10;
    offset = parseInt(page) * perPage - perPage;

    /**
     *  If offset is negative, set it to 0
     */
    if (offset < 0) {
        offset = 0;
    }

    /**
     *  Set cookie for PHP to load the right content
     *  e.g tables/tasks/list-done/offset
     */
    mycookie.set('tables/' + table + '/offset', offset, 1);

    mytable.reload(table, offset);
});
