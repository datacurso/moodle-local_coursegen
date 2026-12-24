# Course Creator AI

The **Datacurso Course Creator AI** plugin empowers Moodle teachers to **generate complete courses automatically using artificial intelligence**.  
It offers two flexible creation modes — via a **syllabus** or through an **instructional design model** — allowing teachers to build structured, pedagogically sound courses in minutes.

This plugin also enables the **independent creation of activities** within any existing course, giving educators the ability to enhance their classes with AI-generated learning activities at any time.

This plugin is part of the suite of **Datacurso AI Plugin Suite**.

## The Datacurso AI Plugin Suite

Transform Moodle into a **smarter, faster, and more engaging learning platform** with the **Datacurso AI Plugin Suite** — a collection of next-generation tools that bring artificial intelligence directly into your LMS.  
All plugins in this suite are powered by the **Datacurso AI Provider**.

### Explore the Suite

- **[Ranking Activities AI](https://moodle.org/plugins/local_datacurso_ratings)**
  Empower students to rate course activities while AI analyzes feedback and provides deep insights to educators.

- **[Forum AI](https://moodle.org/plugins/local_forum_ai)**  
  Introduce an AI assistant into your forums that contributes to discussions and keeps engagement alive.

- **[Assign AI](https://moodle.org/plugins/local_assign_ai)**  
  Let AI review student submissions, suggest feedback, and support teachers in the grading process.

- **[Share Certificate AI](https://moodle.org/plugins/local_socialcert)**  
  Celebrate achievements automatically! AI generates personalized social media posts when students earn certificates.

- **[Student Life Story AI](https://moodle.org/plugins/report_lifestory)**  
  Gain a complete view of student performance with AI-generated summaries across all enrolled courses.

## Key Features

- **Full Course Generation:** Create entire Moodle courses automatically based on a syllabus or instructional model.  
- **AI-Powered Activities:** Generate interactive, engaging activities that align with your course objectives.  
- **Instructional Flexibility:** Combine AI creativity with structured educational models to ensure quality learning experiences.  
- **Independent Activity Creation:** Add new AI-generated activities to any course on demand. 


## Pre-requisites

1. Moodle Workplace 4.5 (the plugin depends on `tool_tenant` and `tool_wp`)
2. Install the Moodle AI provider **DataCurso AI Provider**. Download it for free from [https://moodle.org/plugins/aiprovider_datacurso/versions](https://moodle.org/plugins/aiprovider_datacurso/versions).
3. In the DataCurso AI Provider settings, configure a valid license key as documented at [https://docs.datacurso.com/index.php?title=Datacurso_AI_Provider#Getting_license_keys](https://docs.datacurso.com/index.php?title=Datacurso_AI_Provider#Getting_license_keys).

### IMPORTANT
This plugin will not function unless the **DataCurso AI Provider** plugin is installed and licensed.

## Installing via uploaded ZIP file

1. Log in to your Moodle site as an admin and go to `Site administration > Plugins > Install plugins`.
2. Upload the ZIP file with the plugin code. You should only be prompted to add
   extra details if your plugin type is not automatically detected.
3. Check the plugin validation report and finish the installation.

## Installing manually

The plugin can be also installed by putting the contents of this directory to

`{your/moodle/dirroot}/local/coursegen`

Afterwards, log in to your Moodle site as an admin and go to `Site administration > Notifications` to complete the installation.

Alternatively, you can run

```bash
php admin/cli/upgrade.php
```

to complete the installation from the command line.

## Manage system instructions

System instructions let you define reusable guidance that reinforces the selected context (`Syllabus` or `Custom prompt`) when creating a course.
They describe how the AI should generate content: tone, structure, level of detail, constraints, and specific rules that must always be respected while producing sections, activities, and resources.

To manage system instructions:

1. Log in to your Moodle site as an admin and go to `Site administration > Plugins > Course Creator AI > Manage system instructions`.
   
  ![Manage system instructions](./_docs/images/local_coursegen_manage_system_instructions.png)

1. Click on `Add new system instruction` to create a new instruction.

  ![Add system instruction](./_docs/images/local_coursegen_add_system_instruction.png)

2. Fill in the form fields:
   - **Name**: Enter a clear name for the system instruction you will reuse across courses.
   - **Description**: Provide detailed rules and guidelines the AI must follow when generating course content (e.g. structure of sections and activities, constraints, etc.).
   - Click on `Save changes`.

![System instruction form](./_docs/images/local_coursegen_system_instruction_form.png)

1. You can edit or delete system instructions at any time with the `Edit` and `Delete` buttons from the ***Manage system instructions*** page.

  ![Edit or delete system instructions](./_docs/images/local_coursegen_edit_or_delete_system_instructions.png)


## Multi-tenancy (Moodle Workplace)

This version of the plugin runs only on Moodle Workplace 4.5 and is aware of Workplace tenants.

### Each tenant is fully independent

- Every tenant has its own plugin configuration: the AI service URLs, the subsections option, the import into an existing course, every image generation setting and its system instructions. There is no site-wide layer: a value a tenant has not set uses the plugin default.
- The course planning flow, the activity generation flow and the image policy sent to the AI service always use the values of the current user's tenant.
- Every configuration page (`General settings`, `Development settings`, `Manage image generation`, `Manage system instructions`) shows a notice at the top with the tenant the values apply to, for example: *These settings only apply to the tenant "Tenant A"*. There is no tenant selector.

### Who can edit what

| Page | Capability | Site administrator | Tenant administrator |
|------|------------|--------------------|----------------------|
| General settings / Development settings | `local/coursegen:managetenantsettings` | Tenant they are currently in | Own tenant only |
| Manage image generation | `local/coursegen:manageimagegeneration` | Tenant they are currently in | Own tenant only |
| Manage system instructions | `local/coursegen:managesysteminstructions` | Tenant they are currently in | Own tenant only |
| Create a new course with AI | `moodle/course:create`, `moodle/course:view`, `local/coursegen:createcoursewithai` and `local/coursegen:createactivitywithai` in a category | Yes | Yes, in the tenant category |

The plugin capabilities are granted to the Workplace `Tenant administrator` role on install and upgrade, so tenant administrators find these pages under the plugin category of the Workplace admin tree. Pages and web services never accept a tenant parameter: they always work on the tenant of the current user. To configure another tenant, a site administrator first switches to it with the Workplace tenant switcher.

### System instructions per tenant

- System instructions are private to their tenant: other tenants cannot see them nor use them to plan a course.
- Instruction names are unique within a tenant and may be reused by other tenants.
- When a tenant is deleted, its settings and instructions are removed.

### Upgrading from a single-tenant version

The upgrade moves the existing site data to the Workplace **Default tenant**: the plugin settings stored in `config_plugins` (service URLs, subsections and image generation settings) and the existing system instructions. A value the Default tenant already had is kept. Other tenants start with the plugin defaults and no instructions.

## Create a Course with Datacurso AI

Follow these steps to create a new course using the Datacurso AI workflow:

### Open the course creation page
- **Path A**: `Site administration > Courses > Manage courses and categories` and click the **Create new course** button.

    ![Create course path A](./_docs/images/local_coursegen_create_course_path_a.png)

- **Path B**: From your **My courses area**, click the **Create course** button.

    ![Create course path B](./_docs/images/local_coursegen_create_course_path_b.png)

    On fresh Moodle 5.2 installs the My courses page is disabled by default; enable it in `Site administration > Appearance > Navigation > Enable My courses` to use this path.

### Fill in basic course details
- Complete standard fields like `Course full name`, `Course short name`, `Course category`, `Course format`, and any other  required fields.

  ![Fill in basic course details](./_docs/images/local_coursegen_fill_in_basic_course_details.png) 

### Configure the Datacurso section

The `Datacurso` section lets you define the context that the AI will use to understand the course you want to create, the language in which it should respond, and whether it should generate images. It is divided into five main configuration areas:

- **1. AI response language**
  - Use the **AI response language** selector to choose the language in which the AI will respond and generate the course content.
  - This value is saved per course and reused across AI interactions (planning, adjusting the plan, and course creation).

  ![AI response language](./_docs/images/local_coursegen_ai_response_language.png)

- **2. Images for the course**
  - Use the **Images for the course** selector to decide whether the AI should generate images for sections, activities and other visual elements of the course.
  - By default this is set to **Do not generate images**.
  - **Important:** Enabling image generation may drastically increase the number of credits consumed in your Datacurso AI Provider license key, because each generated image uses additional credits.

  ![Image generation option](./_docs/images/local_coursegen_image_generation_option.png)

- **3. Context type**
  - Use the **Context Type** selector to choose how you will provide the main context for the course:
    - **Custom prompt**: You describe the course context manually.
    - **Upload Syllabus (PDF)**: You provide an existing syllabus document.

    ![Context type](./_docs/images/local_coursegen_context_type.png)

- **4. Context details**
  - **If you choose Custom prompt**
    - A textarea labeled **Prompt for AI** appears.
    - Enter a clear and detailed prompt that describes how you want the course to be generated (objectives, student profile, content, level, constraints, examples, etc.).
    
    ![Custom prompt](./_docs/images/local_coursegen_custom_prompt.png)

  - **If you choose Upload Syllabus (PDF)**
    - A file picker labeled **Upload Syllabus PDF** appears.
    - Upload a PDF with the course syllabus. It will be sent to the AI for context analysis.
    
    ![Upload Syllabus](./_docs/images/local_coursegen_upload_syllabus.png)

- **5. Optional system instructions (for any context type)**
  - You can reinforce **either** context type (`Custom prompt` or `Syllabus`) with a reusable system instruction.
  - Tick the checkbox **Check to use a system instruction** to enable this feature.
  - If there are system instructions configured (see [Manage system instructions](#manage-system-instructions)):
    - A selector labeled **System instruction to apply** appears with the available options.
    - The selected system instruction will be applied together with the chosen context (prompt or syllabus) when generating the course.
  - If there are no system instructions configured:
    - A notice is shown with a link to the ***Manage system instructions*** page so you can create them.

  ![System instruction to apply](./_docs/images/local_coursegen_system_instruction_to_apply.png)

### Plan with AI

- Click **Create with AI** to start the AI planning process.

  ![Create with AI button](./_docs/images/local_coursegen_create_with_ai_button.png)

- A modal window will open and display the planning progress.

  ![Planning progress](./_docs/images/local_coursegen_planning_progress.png)

- Once the plan is generated, you can optionally adjust it by clicking **Adjust course planning**, then provide a prompt with your instructions to re-plan.

  ![Adjust course planning](./_docs/images/local_coursegen_adjust_course_planning.png)

- The progress of the plan adjustment will be displayed in the modal window.

  ![Plan adjustment progress](./_docs/images/local_coursegen_plan_adjustment_progress.png)

### Create the course
- When the planning looks good, click **Accept and create course**.

    ![Accept and create course](./_docs/images/local_coursegen_accept_and_create_course.png)

- This starts creating the course with planned content.
- The modal will show real-time updates for each phase of the process.

    ![Creating course](./_docs/images/local_coursegen_creating_course.png)

- Once the process is completed, it redirects to the created course.

    ![Created course](./_docs/images/local_coursegen_created_course.png)

### IMPORTANT!
- Do not close the modal window during the planning or creation process to avoid issues with course creation.

## Create an Activity with Datacurso AI

### Check the Datacurso context

Before using the AI activity creator, confirm that the course already has a **Datacurso context** defined.

If the course **already has a context** (for example, an *Instructional Model* or an *uploaded Syllabus PDF*), the AI will automatically use it to generate the activity.

If the course **does not have a context yet**, you can set it from the course settings:

1. Open the course and click **Edit settings**.

![Edit settings](./_docs/images/local_coursegen_edit_settings.png)

3. Go to the **Datacurso** section. The following options will be displayed:  

- **1. Context type**
  - Use the **Context Type** selector to choose how you will provide the main context for the course:
    - **Custom prompt**: You describe the course context manually.
    - **Upload Syllabus (PDF)**: You provide an existing syllabus document.

    ![Context type](./_docs/images/local_coursegen_context_type.png)

- **2. Context details**
  - **If you choose Custom prompt**
    - A textarea labeled **Prompt for AI** appears.
    - Enter a clear and detailed prompt that describes how you want the course to be generated (objectives, student profile, content, level, constraints, examples, etc.).
    
    ![Custom prompt](./_docs/images/local_coursegen_custom_prompt.png)

  - **If you choose Upload Syllabus (PDF)**
    - A file picker labeled **Upload Syllabus PDF** appears.
    - Upload a PDF with the course syllabus. It will be sent to the AI for context analysis.
    
    ![Upload Syllabus](./_docs/images/local_coursegen_upload_syllabus.png)

Once the Datacurso context is set at the course level, it will be automatically reused for all AI-generated activities within that course.

### Start the activity creation

- Enter to the course view and turn the **Edit mode** on.

    ![Edit mode](./_docs/images/local_coursegen_edit_mode.png) 

- Next to the standard **Add activity or resource** button, click the new button **Add activity or resource with AI**.

    ![Add activity or resource with AI](./_docs/images/local_coursegen_add_activity_or_resource_with_ai.png)

### Provide the activity prompt
- A modal window with a chat input will open. Enter a clear prompt describing the activity you want to create (e.g., type of activity, learning objectives, instructions, etc.).

    ![Activity prompt](./_docs/images/local_coursegen_activity_prompt.png)

### Optional: Images in the activity
- Use the combobox to choose whether the activity should include images. By default this is set to **No not generate images**.

    ![Images in the activity](./_docs/images/local_coursegen_images_in_the_activity.png)
 
- If you want to generate images, select **Generate images**.

    ![Generate images](./_docs/images/local_coursegen_generate_images.png)

### Start creation
- Press **Enter** in the text field or click the **Send** icon button to begin creating the activity with AI.

    ![Start creation](./_docs/images/local_coursegen_start_creation.png)

- The modal will display real-time progress updates for each phase of the process.

    ![Progress updates](./_docs/images/local_coursegen_progress_updates.png)

- Once the process is completed, it redirects to the created activity.

    ![Created activity](./_docs/images/local_coursegen_created_activity.png)

### IMPORTANT!
- Do not close the modal window until the process has fully completed to avoid issues with activity creation.
- If the server stops a course or activity creation half-way (fatal error or restart), it can be tried again one hour later. A course that had already been created is not created again: open it and check it, as its content may be incomplete.

## Import into an existing course

Off by default (*Allow importing into an existing course*, in the general settings of each tenant). When enabled, a generated course can be imported into a course that already exists instead of creating a new one:

- The target course is copied with its settings, participants, roles, groups and grades, and the generated content is imported into the copy (replacing or adding to its content, per *Import content mode*).
- **The copy is a new course with a new id.** It takes the names and the idnumber of the original, so whatever identifies the course by idnumber (an enrolment sync, for example) follows the course in use. Whatever refers to the original by its id (logs, badges, certificates, reports, integrations keyed by course id) stays with the original, which is renamed, hidden and kept as a backup.
- Only one import runs on a course at a time; a second one is refused without changing anything.
- If the process running an import dies (time or memory limit, a restart of the service), the import is rolled back from what it recorded: the scheduled task *Roll back interrupted imports into existing courses* runs every 15 minutes, and a new import on the same course rolls it back first. The original gets its names, visibility and idnumber back and the generated course is kept.
- The user needs, on the target course, the right to back it up and restore it with user data, to change its visibility, to update it and to change its short and full names; on its category, the right to create courses and to restore user data.

### Recommended roles

- **AI course creator** (`editingteachercoursegenai`), assignable on the site, carries the right to create courses with AI.
- **AI course creator and importer** (`editingteachercoursegenimportai`) is only created once the import is enabled. It adds the user data backup and restore rights and is assignable on categories and courses, never on the whole site: assign it on the category that holds the target courses, together with the creator role on the site.

## Request limit

Each user can start a limited number of AI flows. The Datacurso AI service counts only the start of a flow, never the calls inside an already started one:

- Starting a course (`/course/init`): 5 per day by default.
- Starting an activity (`/activity/init`): 20 per hour by default, with its own counter.

Planning, progress checks, feedback, file uploads and the live stream of a flow already started do not consume the limit and are not refused by it. The live stream runs in the browser and does not go through the provider; it is covered because it can only open the stream of a thread created by a counted start. When the limit refuses a start, the course wizard and the activity creation show the message with the time to try again. The value can be lowered for each tenant in the provider settings (Datacurso AI provider, request limit of Course Creator AI); tenants that share one licence share the strictest of their limits. The AI service enforces the default as a maximum: a higher value, or the limit switched off in Moodle, has no effect, and only DataCurso support can raise it for a site. What can be switched off there is the "one request at a time" rule.

## License

2025 Data Curso LLC <https://datacurso.com>

This program is free software: you can redistribute it and/or modify it under
the terms of the GNU General Public License as published by the Free Software
Foundation, either version 3 of the License, or (at your option) any later
version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY
WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
PARTICULAR PURPOSE.  See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with
this program.  If not, see <https://www.gnu.org/licenses/>.