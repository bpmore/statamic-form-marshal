import { components, inertia } from '@statamic/cms/api';
import FormEditor from './components/FormEditor.vue';
import Approvals from './pages/Approvals.vue';
import Cleanup from './pages/Cleanup.vue';
import Report from './pages/Report.vue';

inertia.register('form-marshal/Report', Report);
inertia.register('form-marshal/Approvals', Approvals);
inertia.register('form-marshal/Cleanup', Cleanup);
components.register('form-marshal-editor', FormEditor);
components.append('form-marshal-editor', { props: {} });
