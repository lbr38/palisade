class Panel {
    /**
     * Open a slide panel and load its content, by name
     * @param {string} name
     * @returns {Promise}
     */
    get(name)
    {
        // Print a loading icon on the bottom of the page
        mylayout.printLoading();

        if ($('.slide-panel-container[slide-panel="' + name + '"]').length == 0) {
            // Create an empty panel container, append it to the body and show it
            var html  = '<div class="slide-panel-container" slide-panel="' + name + '">';
            html += '<div class="slide-panel">';
            html += '<div class="flex justify-end">';
            html += '<img src="/assets/icons/close.svg" class="slide-panel-close-btn float-right lowopacity" slide-panel="' + name + '" title="Close" />';
            html += '</div>';
            html += '<div class="flex justify-center align-item-center height-100">';
            html += '<img src="/assets/icons/loading.svg" class="icon-np" />';
            html += '</div>';
            html += '</div>';
            html += '</div>';
            $('body').append(html);
        }

        $('.slide-panel-container[slide-panel="' + name + '"]').css({
            visibility: 'visible'
        }).promise().done(function () {
            $('.slide-panel-container[slide-panel="' + name + '"]').find('.slide-panel').animate({
                right: '0'
            }, window.innerWidth >= 1025 ? 200 : 100);
        });

        return new Promise((resolve, reject) => {
            ajaxRequest(
                // Controller:
                'general',
                // Action:
                'get-panel',
                // Data:
                {
                    name: name
                },
                // Print success alert:
                false,
                // Do not print error alert (it is printed below)
                false
            ).then(() => {
                const content = $(jsonValue.message);

                // If the root element is a slide-panel, get its content, otherwise get the content of the slide-panel child
                const html = (content.is('.slide-panel') ? content : content.find('.slide-panel')).html();

                // If panel content was not found in the response, reject the promise
                if (html === undefined) {
                    console.error('Panel content was not found in the response');
                    reject('Panel content was not found');
                    return;
                }

                // Replace current panel content with the content from the response
                $('.slide-panel-container[slide-panel="' + name + '"]').find('.slide-panel').html(html);

                resolve('Panel retrieved successfully');
            }).catch(e => {
                // Log error to console
                console.error('Failed to get panel: ' + e);

                // Print error to the user
                myalert.print(e, 'error');

                // Reject promise
                reject('Failed to get panel: ' + e);
            }).finally(() => {
                // Hide loading icon
                mylayout.hideLoading();
            });
        });
    }

    /**
     * Close a panel by name, or all the opened panels if no name is specified
     * @param {string|null} name
     */
    close(name = null)
    {
        const container = name != null ? $('.slide-panel-container[slide-panel="' + name + '"]') : $('.slide-panel-container');

        container.find('.slide-panel').animate({
            right: '-1000px',
        }, window.innerWidth >= 1025 ? 200 : 100).promise().done(function () {
            container.remove();
        });
    }
}
