import React, {
  useState,
  useEffect,
  useId,
  Children,
  isValidElement,
} from 'react';
import './VerticalTabs.css';

// Helper function to check if a child is a VerticalTab component
const isVerticalTab = child => {
  if (!isValidElement(child)) {
    return false;
  }

  // Check by component type name
  if (child.type && child.type.name === 'VerticalTab') {
    return true;
  }

  // Check by displayName (for MDX)
  if (child.type && child.type.displayName === 'VerticalTab') {
    return true;
  }

  // Check by data attribute as fallback
  if (child.props && child.props['data-component'] === 'VerticalTab') {
    return true;
  }

  return false;
};

// Helper function to check if a child is a VerticalTabPanel component
const isVerticalTabPanel = child => {
  if (!isValidElement(child)) {
    return false;
  }

  // Check by component type name
  if (child.type && child.type.name === 'VerticalTabPanel') {
    return true;
  }

  // Check by displayName (for MDX)
  if (child.type && child.type.displayName === 'VerticalTabPanel') {
    return true;
  }

  // Check by data attribute as fallback
  if (child.props && child.props['data-component'] === 'VerticalTabPanel') {
    return true;
  }

  return false;
};

// Helper function to extract text from React elements
const extractText = element => {
  if (typeof element === 'string') {
    return element;
  }
  if (typeof element === 'number') {
    return element.toString();
  }
  if (Array.isArray(element)) {
    return element.map(extractText).join('');
  }
  if (
    React.isValidElement(element) &&
    element.props &&
    element.props.children
  ) {
    return extractText(element.props.children);
  }
  return '';
};

// Helper function to create a URL-friendly slug from tab title
const createSlug = title => {
  return title
    .toLowerCase()
    .replace(/[^\w\s-]/g, '') // Remove special characters except spaces and hyphens
    .replace(/\s+/g, '-') // Replace spaces with hyphens
    .replace(/-+/g, '-') // Replace multiple hyphens with single hyphen
    .trim('-'); // Remove leading/trailing hyphens
};

const VerticalTabs = ({ children }) => {
  const [activeTab, setActiveTab] = useState(0);
  const idPrefix = useId();

  // Parse children to find VerticalTab and VerticalTabPanel components
  const childrenArray = Children.toArray(children);
  const tabElements = childrenArray.filter(isVerticalTab);
  const panelElements = childrenArray.filter(isVerticalTabPanel);

  // Match tabs with panels by order
  const tabs = tabElements.map((tabElement, index) => {
    const panelElement = panelElements[index] || null;

    // Extract tab content (should be the title/description text)
    const tabContent = extractText(tabElement.props.children);

    // Parse tab content - format: "💧 Drupal Foundation | Core platform"
    const parts = tabContent.split(' | ');
    const titlePart = parts[0] || '';
    const shortDesc = parts[1] || '';

    // Extract icon and title from first part
    const iconMatch = titlePart.match(/^(\S+)\s+(.+)$/);
    const icon = iconMatch ? iconMatch[1] : '📄';
    const title = iconMatch ? iconMatch[2] : titlePart || 'Untitled Tab';

    return {
      icon,
      title,
      shortDesc,
      slug: createSlug(title),
      content: panelElement ? panelElement.props.children : null,
    };
  });

  // Effect to handle hash changes and set active tab from URL hash
  useEffect(() => {
    const handleHashChange = () => {
      const hash = window.location.hash.slice(1); // Remove the # symbol
      if (hash) {
        const tabIndex = tabs.findIndex(tab => tab.slug === hash);
        if (tabIndex !== -1) {
          setActiveTab(tabIndex);
        }
      }
    };

    // Set initial active tab from hash on mount
    handleHashChange();

    // Listen for hash changes
    window.addEventListener('hashchange', handleHashChange);

    return () => {
      window.removeEventListener('hashchange', handleHashChange);
    };
  }, [tabs]);

  // Function to handle tab click and update URL hash
  const handleTabClick = index => {
    setActiveTab(index);
    const slug = tabs[index]?.slug;
    if (slug) {
      // Update URL hash without triggering page scroll
      const newUrl = `${window.location.pathname}${window.location.search}#${slug}`;
      window.history.replaceState(null, '', newUrl);
    }
  };

  // Arrow keys, Home and End move between tabs per the WAI-ARIA tabs pattern.
  const handleTabKeyDown = (event, index) => {
    const last = tabs.length - 1;
    const targets = {
      ArrowDown: index === last ? 0 : index + 1,
      ArrowRight: index === last ? 0 : index + 1,
      ArrowUp: index === 0 ? last : index - 1,
      ArrowLeft: index === 0 ? last : index - 1,
      Home: 0,
      End: last,
    };

    if (!(event.key in targets)) {
      return;
    }

    event.preventDefault();

    const target = targets[event.key];

    handleTabClick(target);

    const tabList = event.currentTarget.parentElement;

    if (tabList && tabList.children[target]) {
      tabList.children[target].focus();
    }
  };

  if (tabs.length === 0) {
    return (
      <div>
        <p>No tabs found. Use VerticalTab and VerticalTabPanel components:</p>
        <pre>{`<VerticalTabs>
  <VerticalTab>💧 Title | Description</VerticalTab>
  <VerticalTabPanel>Content here</VerticalTabPanel>
</VerticalTabs>`}</pre>
      </div>
    );
  }

  return (
    <div className="vertical-features">
      <div className="vertical-layout">
        <div className="sidebar">
          <div className="sidebar-header">Select a feature tab below</div>
          <div
            className="tab-list"
            role="tablist"
            aria-orientation="vertical"
            aria-label="Feature areas"
          >
            {tabs.map((tab, index) => (
              <button
                key={index}
                type="button"
                role="tab"
                id={`${idPrefix}-tab-${index}`}
                aria-selected={activeTab === index}
                aria-controls={`${idPrefix}-panel-${index}`}
                tabIndex={activeTab === index ? 0 : -1}
                className={`tab-item ${activeTab === index ? 'active' : ''}`}
                onClick={() => handleTabClick(index)}
                onKeyDown={event => handleTabKeyDown(event, index)}
              >
                <span className="tab-content">
                  <span className="tab-title">
                    <span className="tab-icon" aria-hidden="true">
                      {tab.icon}
                    </span>
                    {tab.title}
                  </span>
                  {tab.shortDesc && (
                    <span className="tab-desc">{tab.shortDesc}</span>
                  )}
                </span>
              </button>
            ))}
          </div>
        </div>

        <div className="content-area">
          {/* Every tab keeps a panel so its 'aria-controls' resolves; only
              the active panel mounts its content. */}
          {tabs.map((tab, index) => (
            <div
              key={index}
              className="content-panel"
              role="tabpanel"
              id={`${idPrefix}-panel-${index}`}
              aria-labelledby={`${idPrefix}-tab-${index}`}
              tabIndex={0}
              hidden={activeTab !== index}
            >
              {activeTab === index && (
                <>
                  <div className="content-header">
                    <h2>
                      {tab.icon} {tab.title}
                    </h2>
                    {tab.shortDesc && (
                      <p className="content-subtitle">{tab.shortDesc}</p>
                    )}
                  </div>

                  <div className="content-body">{tab.content}</div>
                </>
              )}
            </div>
          ))}
        </div>
      </div>
    </div>
  );
};

export default VerticalTabs;
