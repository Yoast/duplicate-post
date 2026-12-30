/* global $e, elementor */

// The page that the script handled last: its ID, and whether it is a Rewrite & Republish copy.
let handledPageId = null;
let isHandledPageRewriteCopy = false;

// The ID of the warning that was shown last.
let lastWarningId = null;

/**
 * Hides the Save as Template option.
 *
 * @returns {void}
 */
function duplicatePostHideSaveTemplate() {
	const documentOptionsMenu = window.elementorV2?.editorAppBar?.documentOptionsMenu;

	if ( ! documentOptionsMenu?.registerAction ) {
		return;
	}

	documentOptionsMenu.registerAction( {
		group: "save",
		id: "document-save-as-template",
		priority: 20,
		overwrite: true,
		props: { visible: false },
	} );
}

/**
 * Gives the button that publishes the text for a Rewrite & Republish copy.
 *
 * @param {string} translation The translation of the text.
 * @param {string} text The text in English.
 *
 * @returns {string} The text of the plugin when the open page has one, otherwise the translation.
 */
function duplicatePostFilterPublishText( translation, text ) {
	if ( text !== "Publish" ) {
		return translation;
	}

	const openDocument = window.elementor?.documents?.getCurrent?.();
	// Before Elementor has opened the first page, and between two pages, there is no open document.
	const config = openDocument ? openDocument.config : window.elementor?.config?.initial_document;
	const republishText = config?.duplicatePost?.republishText;

	return typeof republishText === "string" && republishText !== "" ? republishText : translation;
}

/**
 * Closes the warning of the previous page, and shows the one of the open page.
 *
 * @param {number} pageId The ID of the open page.
 * @param {?Object} warning The warning of the open page: its text and, when it has a link, the text and the URL of the link.
 *
 * @returns {void}
 */
function duplicatePostUpdateWarning( pageId, warning ) {
	const editorNotifications = window.elementorV2?.editorNotifications;

	if ( lastWarningId && editorNotifications?.dismissNotification ) {
		editorNotifications.dismissNotification( lastWarningId );
	}
	lastWarningId = null;

	if ( ! warning || ! editorNotifications?.notify ) {
		return;
	}

	// Elementor ignores a warning with the ID of one that is still closing, so each page has its own ID.
	const notification = {
		id: `duplicate-post-has-rewrite-copy-${ pageId }`,
		type: "default",
		message: warning.text,
		// The longest time that a browser timer accepts, so that the warning stays until the user closes it.
		autoHideDuration: 2147483647,
	};

	if ( warning.url ) {
		notification.additionalActionProps = [
			{
				size: "small",
				variant: "contained",
				href: warning.url,
				target: "_blank",
				children: warning.linkText,
			},
		];
	}

	editorNotifications.notify( notification );
	lastWarningId = notification.id;
}

/**
 * Loads the editor window again for a page.
 *
 * @param {number} pageId The ID of the page.
 *
 * @returns {void}
 */
function duplicatePostLoadEditorAgain( pageId ) {
	const url = new URL( window.location.href );

	url.searchParams.set( "post", pageId );
	url.searchParams.delete( "active-document" );

	window.location.assign( url.toString() );
}

/**
 * Hooks into Elementor on initialization.
 *
 * @returns {void}
 */
function duplicatePostOnElementorInitialize() {

	/**
	 * Class that defines the redirect action to execute after republishing.
	 */
	class RedirectAfterRepublish extends $e.modules.hookUI.After {

		/**
		 * Gets the command to run on.
		 *
		 * @returns {string} The command.
		 */
		getCommand() {
			return "document/save/save";
		}

		/**
		 * Gets the conditions on which to run on.
		 *
		 * @param {Object} args The arguments to use.
		 *
		 * @returns {boolean} Whether the post status is that of a published post.
		 */
		getConditions( args ) {
			const { status } = args;

			return status === "publish";
		}

		/**
		 * Gets the ID of the action.
		 *
		 * @returns {string} The ID.
		 */
		getId() {
			return "redirect-after-republish";
		}

		/**
		 * Applies the redirect if the condtions are met.
		 *
		 * @param {Object} args The arguments to use.
		 *
		 * @returns {void}
		 */
		apply( args ) {
			const pageData = ( args.document || elementor.documents.getCurrent() )?.config?.duplicatePost;

			if ( args.status === "publish" && pageData?.rewriting === true && pageData.originalEditURL ) {
				window.location.assign( pageData.originalEditURL );
			}
		}
	}

	/**
	 * Class that defines the action to execute when the editor has opened a page.
	 */
	class FollowOpenPage extends $e.modules.hookUI.After {

		/**
		 * Gets the command to run on.
		 *
		 * @returns {string} The command.
		 */
		getCommand() {
			return "editor/documents/attach-preview";
		}

		/**
		 * Gets the ID of the action.
		 *
		 * @returns {string} The ID.
		 */
		getId() {
			return "duplicate-post-follow-open-page";
		}

		/**
		 * Brings the editor in line with the page that was opened.
		 *
		 * @returns {void}
		 */
		apply() {
			const openDocument = elementor.documents.getCurrent();

			if ( ! openDocument ) {
				return;
			}

			const pageId = Number( elementor.documents.getInitialId() );

			// Another open document is not another page: it is the site settings or a component.
			if ( pageId === handledPageId || Number( elementor.documents.getCurrentId() ) !== pageId ) {
				return;
			}

			const pageData = openDocument.config?.duplicatePost;
			const isRewriteCopy = pageData?.rewriting === true;

			if ( handledPageId !== null && ( isHandledPageRewriteCopy || isRewriteCopy ) ) {
				duplicatePostLoadEditorAgain( pageId );
				return;
			}

			handledPageId = pageId;
			isHandledPageRewriteCopy = isRewriteCopy;

			if ( isRewriteCopy ) {
				duplicatePostHideSaveTemplate();
			}

			duplicatePostUpdateWarning( pageId, pageData?.rewriteCopyWarning || pageData?.originalChangedWarning );
		}
	}

	$e.hooks.registerUIAfter( new RedirectAfterRepublish() );
	$e.hooks.registerUIAfter( new FollowOpenPage() );
}

// Wait on `window.elementor`.
jQuery( window ).on( "elementor:init", () => {
	if ( window.wp?.hooks?.addFilter ) {
		window.wp.hooks.addFilter( "i18n.gettext_elementor", "duplicate-post/republish-button", duplicatePostFilterPublishText );
	}

	// Wait on Elementor app to have started.
	window.elementor.on( "panel:init", () => {
		duplicatePostOnElementorInitialize();
	} );
} );
